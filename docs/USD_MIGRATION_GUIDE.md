# USD Migration Guide

## Overview
This system has been converted to use **USD as the primary currency** instead of VND. VND is now only displayed as an optional reference conversion.

## Changes Made

### 1. Exchange Rate Configuration
- Created `/config/exchange_rate.php` with helper functions
- Exchange rate is now only used for **display purposes** (VND equivalent)
- All calculations and database storage use **USD**

### 2. Database Schema Updates

#### Required Database Changes:
You need to convert existing VND values to USD in your database:

```sql
-- Update Users table - convert balance from VND to USD
-- Example: If 1 USD = 25,000 VND
UPDATE Users 
SET sodu = sodu / 25000
WHERE sodu IS NOT NULL;

-- Update product_orders table - convert prices from VND to USD
UPDATE product_orders 
SET price = price / 25000
WHERE price IS NOT NULL;

-- Update Transactions table - convert amounts from VND to USD
UPDATE Transactions 
SET amount = amount / 25000
WHERE amount IS NOT NULL;
```

**IMPORTANT:** 
- Backup your database before running these queries!
- Adjust the division value (25000) to match your actual exchange rate
- Run these updates during maintenance window

### 3. Code Changes

#### Before (VND-based):
```php
$priceVND = convertUSDtoVND($priceUSD);
if ($user['sodu'] < $priceVND) {
    // Error: insufficient balance
}
```

#### After (USD-based):
```php
$totalPriceUSD = $pricePerUnit * $quantity;
if ($user['sodu'] < $totalPriceUSD) {
    // Error: insufficient balance
}
```

### 4. Display Changes

#### Balance Display:
- **Primary:** `$123.45` (USD)
- **Reference:** `≈ 3,086,250 VND` (optional)

#### Product Prices:
- **Primary:** `$5.99` (USD)
- **Reference:** `≈ 149,750 VND` (optional)

### 5. API Integration
The system now:
- Gets product prices from API in **USD** (using `rate` field)
- Stores all prices in database as **USD**
- Displays VND as calculated reference only

## Files Modified

1. **`/config/exchange_rate.php`** - NEW
   - Functions for USD/VND conversion (display only)
   - Exchange rate management

2. **`/pages/order.php`** - UPDATED
   - All calculations in USD
   - VND shown as reference
   - Database operations in USD
   - Updated UI to show USD prominently

## Testing Checklist

- [ ] Verify product prices display in USD
- [ ] Check user balance shows USD correctly
- [ ] Test order placement with USD pricing
- [ ] Confirm database stores USD values
- [ ] Verify VND reference calculations (optional)
- [ ] Test balance deduction in USD
- [ ] Check transaction history in USD

## Rollback Plan

If you need to rollback to VND:

```sql
-- Convert back to VND (multiply by exchange rate)
UPDATE Users 
SET sodu = sodu * 25000;

UPDATE product_orders 
SET price = price * 25000;

UPDATE Transactions 
SET amount = amount * 25000;
```

Then restore the old code files from backup.

## Notes

- **Currency Symbol:** All displays use `$` for USD
- **Decimal Places:** USD shows 2 decimal places (e.g., `$12.50`)
- **VND Reference:** Optional feature, can be hidden by removing VND display code
- **Exchange Rate:** Update in `/config/exchange_rate.php` as needed

## Support

For questions or issues:
1. Check database values are in USD
2. Verify `exchange_rate.php` configuration
3. Ensure all price calculations use USD
4. Review transaction logs for accuracy