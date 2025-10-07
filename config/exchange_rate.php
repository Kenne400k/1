<?php
/**
 * Exchange Rate Configuration
 * Optional: Only used if you want to display VND equivalent
 */

// Get current exchange rate (USD to VND)
function getExchangeRate() {
    // Static exchange rate or fetch from API
    // Default: 1 USD = 25,000 VND (adjust as needed)
    return 25000;
}

// Convert USD to VND for display purposes only (optional)
function convertUSDtoVND($usd) {
    $rate = getExchangeRate();
    return $usd * $rate;
}

// Format USD amount
function formatUSD($amount) {
    return '$' . number_format($amount, 2);
}

// Format VND amount
function formatVND($amount) {
    return number_format($amount, 0) . ' VND';
}
?>