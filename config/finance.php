<?php

return [
    'auto_post' => filter_var(env('FINANCE_AUTO_POST', true), FILTER_VALIDATE_BOOLEAN),
    // Reverse of usual convention: places Liabilities & Equity on the LEFT and Assets on the RIGHT.
    'balance_sheet_liabilities_first' => filter_var(env('FINANCE_BS_LIABILITIES_FIRST', true), FILTER_VALIDATE_BOOLEAN),
];
