<?php

// Maker–checker (owner, 17 Nov 2026): attendance, sub-bills, tax invoices and salary payouts from this month on
// need the owner's (Super Admin's) approval. Earlier months stay exactly as they were.
return [
    'start' => '2026-10-01',

    // Release 2: new staff and changes of post, rate, bank details and EPF / ESIC / TDS wait for the owner too.
    'staff' => true,

    // Which of attendance, sub-bills, tax invoices and salary payouts still need the owner (owner, 3 Dec 2026): only the
    // attendance. Once it is approved, the sub-bill, the work order's tax invoice and the payout / bank letter follow
    // from it automatically, without another approval. Old approvals of the others are kept, just no longer asked for.
    // The work order's tax invoice is made by itself once all its projects have their sub-bill for the month.
    'auto_tax_invoice' => (bool) env('APPROVALS_AUTO_TAX_INVOICE', true),

    'types' => [
        'attendance' => true,
        'sub_bill' => false,
        'tax_invoice' => false,
        'payout' => false,
    ],
];
