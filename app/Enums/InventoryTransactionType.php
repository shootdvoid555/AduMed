<?php

namespace App\Enums;

enum InventoryTransactionType: string
{
    case Receive = 'receive';
    case Distribute = 'distribute';
}
