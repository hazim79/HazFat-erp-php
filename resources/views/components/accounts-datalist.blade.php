@props(['names'])
<datalist id="hz-accounts">
    @foreach ($names as $id => $name)<option value="{{ $id }}">{{ $id }} {{ $name }}</option>@endforeach
</datalist>
