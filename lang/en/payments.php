<?php

// Payment methods and installments (shared by the Field and the Cash).
return [
    'methods' => [
        'pix' => 'Pix',
        'cash' => 'Cash',
        'card' => 'Card',
        'transfer' => 'Bank transfer',
        'boleto' => 'Boleto',
    ],
    'intervals' => [
        'monthly' => 'Every month',
        'biweekly' => 'Every 15 days',
        'weekly' => 'Every week',
    ],
    'down' => 'Down payment',
    'installment' => 'Installment :number of :count',
    'installment_short' => ':number/:count',
    'single' => 'Single payment',
    'times' => ':count×',
    'line' => ':label · :amount · due on :date',
    'pix' => [
        'title' => 'Pay with Pix',
        'copy' => 'Copy Pix code',
        'copied' => 'Code copied. Paste it in your bank app, under "Pix copy and paste".',
        'help' => 'Open your bank app, choose "Pix copy and paste" and paste the code. Or scan the QR code.',
        'amount' => 'Pix of :amount (:label)',
    ],
];
