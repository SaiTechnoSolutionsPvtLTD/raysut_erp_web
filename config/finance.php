<?php

return [
    'auto_post' => filter_var(env('FINANCE_AUTO_POST', true), FILTER_VALIDATE_BOOLEAN),
];
