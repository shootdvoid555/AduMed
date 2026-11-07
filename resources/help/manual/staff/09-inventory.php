<?php

// Source: User Manual section 3.6.
return [
    'id' => 'inventory',
    'title' => 'Inventory Management',
    'permissions' => ['inventory'],
    'blocks' => [
        ['type' => 'p', 'text' => 'Open Inventory to manage medicines and supplies for your branch.'],
        ['type' => 'list', 'items' => [
            'Dashboard: total items in stock, critical and low supplies, items received and distributed this month, the most used supplies, critical stock alerts and the latest transactions.',
            'Items Record: the list of items with their quantity, expiry date and stock status (In stock, Low stock, Critical or Out of stock). Add or edit items, view batches and item history, or import items from a CSV file.',
            'Receive Stocks: record new stock that arrives. This is available only to the main branch (ST Clinic) and to staff who work across all branches.',
            'Distribute Items: send stock to another branch. The receiving branch must confirm the transfer before the stock is added to its inventory.',
        ]],
    ],
];
