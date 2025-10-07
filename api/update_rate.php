<?php
/**
 * Exchange Rate Update API (Optional)
 * This is only used if you want to display VND equivalents
 * Returns current USD to VND exchange rate
 */

header('Content-Type: application/json');

// Get exchange rate from config
require_once '../config/exchange_rate.php';

$rate = getExchangeRate();

$response = [
    'success' => true,
    'rate' => $rate,
    'formatted' => number_format($rate, 0),
    'currency_from' => 'USD',
    'currency_to' => 'VND',
    'updated_at' => date('Y-m-d H:i:s')
];

echo json_encode($response);
?>