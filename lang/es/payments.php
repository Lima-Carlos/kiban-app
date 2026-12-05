<?php

// Formas de pago y cuotas (compartido por Campo y Caja).
return [
    'methods' => [
        'pix' => 'Pix',
        'cash' => 'Efectivo',
        'card' => 'Tarjeta',
        'transfer' => 'Transferencia',
        'boleto' => 'Boleto',
    ],
    'intervals' => [
        'monthly' => 'Cada mes',
        'biweekly' => 'Cada 15 días',
        'weekly' => 'Cada semana',
    ],
    'down' => 'Anticipo',
    'installment' => 'Cuota :number de :count',
    'installment_short' => ':number/:count',
    'single' => 'Al contado',
    'times' => ':count×',
    'line' => ':label · :amount · vence el :date',
    'pix' => [
        'title' => 'Pagar con Pix',
        'copy' => 'Copiar código Pix',
        'copied' => 'Código copiado. Pégalo en la app de tu banco, en "Pix copia y pega".',
        'help' => 'Abre la app del banco, elige "Pix copia y pega" y pega el código. O lee el código QR.',
        'amount' => 'Pix de :amount (:label)',
    ],
];
