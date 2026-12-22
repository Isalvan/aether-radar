<?php

namespace App\Dto;

enum Signal: string
{
    case Buy = 'buy';
    case WaitPrice = 'wait_price';
    case WaitMoney = 'wait_money';
    case WaitBoth = 'wait_both';
    /** Falta historial para saber si el precio es bueno. */
    case Learning = 'learning';
    /** El precio es bueno, pero Flowt no responde. */
    case MoneyUnknown = 'money_unknown';
    /** La tienda no tiene unidades. */
    case SoldOut = 'sold_out';
}
