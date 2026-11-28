<?php

namespace App\Support\Restaurant;

use App\Models\Company\DiningTable;
use App\Models\Company\Invoice;
use App\Models\Company\Item;
use App\Models\Company\Modifier;
use App\Models\Company\PosShift;
use App\Models\Company\PosTerminal;
use App\Models\Company\RestaurantOrder;
use App\Models\Company\RestaurantOrderLine;
use App\Models\Company\Setting;
use App\Models\User;
use App\Support\CompanyDatabase;
use App\Support\Pos\PosService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * منطق المطعم: الطلب وأسطره وإضافاته، والإرسال لأقسام المطبخ، والإلغاء بعد الإرسال بصلاحية وسبب،
 * ونقل الطاولة، والتوصيل، والدفع في وردية الكاشير (فاتورة بيع عادية تُفكَّك فيها الوجبات إلى مكوّناتها).
 */
final class RestaurantService
{
    public static function settings(): array
    {
        return array_merge(['price_level' => 3, 'delivery_fee' => 0, 'delivery_fee_item_id' => null], (array) Setting::get('restaurant', []));
    }

    public static function openOrder(string $type, ?int $tableId, int $userId, array $extra = []): RestaurantOrder
    {
        if (! array_key_exists($type, RestaurantOrder::TYPES)) {
            throw new InvalidArgumentException('نوع الطلب غير معروف.');
        }
        if ($type === 'dine_in') {
            if (! $tableId || ! DiningTable::where('is_active', true)->whereKey($tableId)->exists()) {
                throw new InvalidArgumentException('اختر الطاولة.');
            }
            if ($open = self::openOrderOn($tableId)) {
                return $open;
            }
        }

        return DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($type, $tableId, $userId, $extra) {
            $date = PosService::businessDate();
            $no = ((int) RestaurantOrder::where('date', $date)->lockForUpdate()->max('order_no')) + 1;

            return RestaurantOrder::create([
                'date' => $date, 'order_no' => $no, 'type' => $type, 'table_id' => $type === 'dine_in' ? $tableId : null,
                'guests' => $extra['guests'] ?? null, 'waiter_id' => $userId, 'status' => 'open', 'opened_at' => now(),
                'customer_name' => $extra['customer_name'] ?? null, 'phone' => $extra['phone'] ?? null, 'address' => $extra['address'] ?? null,
                'account_id' => $extra['account_id'] ?? null, 'area_id' => $extra['area_id'] ?? null,
                'delivery_status' => $type === 'delivery' ? 'pending' : null,
                'delivery_fee' => $type === 'delivery' ? (float) ($extra['delivery_fee'] ?? self::settings()['delivery_fee']) : 0,
            ]);
        });
    }

    public static function openOrderOn(int $tableId): ?RestaurantOrder
    {
        return RestaurantOrder::where('table_id', $tableId)->where('status', 'open')->first();
    }

    /** @param int[] $modifierIds */
    public static function addLine(RestaurantOrder $order, int $itemId, float $qty = 1, array $modifierIds = [], ?string $notes = null): RestaurantOrderLine
    {
        self::assertOpen($order);
        $item = Item::with(['prices', 'units'])->where('is_active', true)->find($itemId);
        if (! $item) {
            throw new InvalidArgumentException('المادة غير موجودة أو موقوفة.');
        }
        $level = (int) self::settings()['price_level'];
        $modifiers = Modifier::whereIn('id', $modifierIds)->where('is_active', true)->get(['id', 'name', 'price']);
        // السطر الجديد نفسه بلا إضافات ولا ملاحظة تُزاد كميته
        if (! $modifiers->count() && ! $notes) {
            $same = $order->lines()->where('item_id', $item->id)->where('status', 'new')->whereNull('notes')
                ->where(fn ($q) => $q->whereNull('modifiers')->orWhereJsonLength('modifiers', 0))->first();
            if ($same) {
                $same->update(['qty' => (float) $same->qty + $qty]);

                return $same;
            }
        }

        return $order->lines()->create([
            'item_id' => $item->id, 'unit_no' => 1, 'qty' => $qty, 'price' => $item->price(1, $level) ?: $item->price(1, 1),
            'modifiers' => $modifiers->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'price' => (float) $m->price])->values()->all(),
            'modifiers_price' => (float) $modifiers->sum('price'), 'notes' => $notes ?: null, 'station_id' => $item->kitchen_station_id, 'status' => 'new',
        ]);
    }

    public static function setQty(RestaurantOrderLine $line, float $qty): void
    {
        if ($line->status !== 'new') {
            throw new InvalidArgumentException('لا تتغير كمية سطر أُرسل للمطبخ؛ ألغه وأضف سطراً جديداً.');
        }
        $qty <= 0 ? $line->delete() : $line->update(['qty' => $qty]);
    }

    /** إلغاء سطر: الجديد يُحذف، والمرسل للمطبخ يحتاج صلاحية وسبباً ويبقى ظاهراً ملغى. */
    public static function voidLine(RestaurantOrderLine $line, User $user, ?string $reason = null): void
    {
        if ($line->status === 'new') {
            $line->delete();

            return;
        }
        if ($line->status === 'void') {
            return;
        }
        if (! $user->hasPermission('restaurant.void_sent')) {
            throw new InvalidArgumentException('لا تملك صلاحية إلغاء صنف بعد إرساله للمطبخ.');
        }
        if (! trim((string) $reason)) {
            throw new InvalidArgumentException('اذكر سبب الإلغاء.');
        }
        $line->update(['status' => 'void', 'void_reason' => trim($reason), 'voided_by' => $user->id]);
    }

    /**
     * إرسال الأسطر الجديدة للمطبخ. يعيد الأقسام التي لها طابعة مع أسطرها (لطباعة تذاكر المطبخ).
     *
     * @return array<int, int[]> رقم القسم => أرقام الأسطر
     */
    public static function send(RestaurantOrder $order): array
    {
        $tickets = [];
        foreach ($order->lines()->where('status', 'new')->get() as $line) {
            $line->update(['status' => 'sent', 'sent_at' => now()]);
            $tickets[(int) $line->station_id][] = $line->id;
        }

        return $tickets;
    }

    /** شاشة المطبخ: قيد التحضير ← جاهز ← قُدِّم. */
    public static function advance(RestaurantOrderLine $line, string $status): void
    {
        $allowed = ['sent' => ['preparing', 'ready'], 'preparing' => ['ready'], 'ready' => ['served']];
        if (! in_array($status, $allowed[$line->status] ?? [], true)) {
            throw new InvalidArgumentException('لا يمكن تغيير حالة السطر هكذا.');
        }
        $line->update(['status' => $status] + ($status === 'ready' ? ['ready_at' => now()] : []));
    }

    public static function transfer(RestaurantOrder $order, int $tableId): void
    {
        self::assertOpen($order);
        if (self::openOrderOn($tableId)) {
            throw new InvalidArgumentException('الطاولة المطلوبة مشغولة.');
        }
        $order->update(['table_id' => $tableId, 'type' => 'dine_in']);
    }

    public static function cancel(RestaurantOrder $order, User $user, ?string $reason = null): void
    {
        self::assertOpen($order);
        DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($order, $user, $reason) {
            foreach ($order->lines()->get() as $line) {
                self::voidLine($line, $user, $reason);
            }
            $order->update(['status' => 'cancelled', 'closed_at' => now(), 'notes' => trim(($order->notes ?? '').' إلغاء: '.$reason)]);
        });
    }

    /**
     * دفع الطلب في وردية الكاشير: يُرسل ما لم يُرسل للمطبخ، ثم فاتورة بيع (الإضافات ضمن السعر، وأجور التوصيل مادة خدمية).
     *
     * @param  array<int, float>  $payments
     */
    public static function pay(RestaurantOrder $order, PosShift $shift, array $payments, array $options = []): Invoice
    {
        self::assertOpen($order);
        $cart = [];
        foreach ($order->lines()->where('status', '!=', 'void')->get() as $l) {
            $cart[] = ['item_id' => $l->item_id, 'unit_no' => $l->unit_no, 'qty' => (float) $l->qty,
                'price' => (float) $l->price + (float) $l->modifiers_price];
        }
        if ((float) $order->delivery_fee > 0) {
            $feeItem = (int) self::settings()['delivery_fee_item_id'];
            if (! $feeItem || ! Item::whereKey($feeItem)->exists()) {
                throw new InvalidArgumentException('حدد مادة أجور التوصيل في تعريفات المطعم.');
            }
            $cart[] = ['item_id' => $feeItem, 'unit_no' => 1, 'qty' => 1, 'price' => (float) $order->delivery_fee];
        }
        if (! $cart) {
            throw new InvalidArgumentException('الطلب فارغ.');
        }

        return DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($order, $shift, $cart, $payments, $options) {
            self::send($order);
            $label = 'طلب '.RestaurantOrder::TYPES[$order->type].' رقم '.$order->order_no
                .($order->table_id ? ' طاولة '.DiningTable::whereKey($order->table_id)->value('name') : '');
            $invoice = PosService::checkout(PosTerminal::findOrFail($shift->terminal_id), $shift, $cart, $payments, $options + [
                'account_id' => $order->account_id, 'notes' => $label, 'restaurant_order_id' => $order->id,
            ]);
            $order->update(['status' => 'paid', 'closed_at' => now(), 'invoice_id' => $invoice->id]);

            return $invoice;
        });
    }

    public static function setDelivery(RestaurantOrder $order, string $status, ?int $driverId = null): void
    {
        if ($order->type !== 'delivery') {
            throw new InvalidArgumentException('الطلب ليس توصيلاً.');
        }
        if ($status === 'out' && ! $driverId && ! $order->driver_id) {
            throw new InvalidArgumentException('اختر السائق.');
        }
        $order->update(array_filter([
            'delivery_status' => $status, 'driver_id' => $driverId ?: $order->driver_id,
            'out_at' => $status === 'out' ? now() : $order->out_at, 'delivered_at' => $status === 'delivered' ? now() : null,
        ], fn ($v) => $v !== null));
    }

    private static function assertOpen(RestaurantOrder $order): void
    {
        if ($order->status !== 'open') {
            throw new InvalidArgumentException('الطلب '.($order->status === 'paid' ? 'مدفوع' : 'ملغى').' ولا يُعدَّل.');
        }
    }
}
