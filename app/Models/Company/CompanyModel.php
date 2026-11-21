<?php

namespace App\Models\Company;

use App\Support\CompanyDatabase;
use Illuminate\Database\Eloquent\Model;

/** أساس نماذج قاعدة الشركة: كلها على اتصال company، والمفتاح رقم يدوي كما في النظام المرجعي. */
abstract class CompanyModel extends Model
{
    protected $connection = CompanyDatabase::CONNECTION;

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];
}
