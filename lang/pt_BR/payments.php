<?php

// Formas de pagamento e parcelas (compartilhado pelo Campo e pelo Caixa).
return [
    'methods' => [
        'pix' => 'Pix',
        'cash' => 'Dinheiro',
        'card' => 'Cartão',
        'transfer' => 'Transferência',
        'boleto' => 'Boleto',
    ],
    'intervals' => [
        'monthly' => 'Todo mês',
        'biweekly' => 'A cada 15 dias',
        'weekly' => 'Toda semana',
    ],
    'down' => 'Entrada',
    'installment' => 'Parcela :number de :count',
    'installment_short' => ':number/:count',
    'single' => 'À vista',
    'times' => ':count×',
    'line' => ':label · :amount · vence em :date',
    'pix' => [
        'title' => 'Pagar com Pix',
        'copy' => 'Copiar código Pix',
        'copied' => 'Código copiado. Cole no app do seu banco, em "Pix copia e cola".',
        'help' => 'Abra o app do banco, escolha "Pix copia e cola" e cole o código. Ou leia o QR Code.',
        'amount' => 'Pix de :amount (:label)',
    ],
];
