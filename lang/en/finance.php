<?php

return [
    'no_fee_items' => 'Add a fee item with an amount on the Finance screen before creating an invoice.',
    'invoice_created' => 'Invoice created.',
    'invoice_exists' => 'This application already has a fee invoice (:number).',
    'invoice_not_open' => 'That invoice is not open for payment.',
    'duplicate_payment' => 'A payment of :amount with reference :reference is already recorded on this invoice. Nothing new was saved.',
    'refund_done' => 'Refund of :amount recorded.',
    'refund_too_much' => 'You can refund at most :amount on this payment.',
    'refund_not_allowed' => 'Only a received payment can be refunded.',
    'refund_gateway_failed' => 'The payment provider refused the refund: :error',
    'refund_config_pending' => 'Configuration pending: online payments are not set up, so this card refund cannot be sent.',
    'deposit_non_refundable' => 'This deposit is non-refundable.',
    'deposit_credited' => 'This deposit was already taken off fee invoice :number, so it cannot be refunded.',
    'plan_locked' => 'This invoice already has payments, so its instalment plan cannot be changed.',
    'plan_open_only' => 'Only unpaid invoices can be split into instalments.',
    'line_not_open' => 'This line is already matched or ignored.',
    'bank_matched' => 'Bank line matched.',
    'allocation_total' => 'The amounts must add up to the bank line (:amount).',
    'allocation_family' => 'All invoices in a split must belong to the same family.',
    'allocation_over' => 'The amount for :number is more than its balance.',
    'allocation_twice' => 'Each invoice can appear only once in a split.',
];
