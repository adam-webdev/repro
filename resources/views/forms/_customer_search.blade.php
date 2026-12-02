{{--
    Pilih customer yang bisa dicari; nama baru tetap bisa dipakai ("customer baru").
    $model : ekspresi Alpine nilai customer, mis. "c.customer"
    $error : ekspresi Alpine path error, mis. "`checks.${i}.customer`"
--}}
@include('forms._text_search', ['model' => $model, 'error' => $error, 'list' => 'cfg.customers', 'what' => 'customer', 'newHint' => 'customer baru'])
