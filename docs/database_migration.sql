-- ============================================
-- USD Migration Script
-- ============================================
-- Purpose: Convert database from VND to USD
-- Date: 2025-10-07
-- 
-- IMPORTANT: 
-- 1. BACKUP YOUR DATABASE BEFORE RUNNING!
-- 2. Adjust EXCHANGE_RATE value as needed
-- 3. Run during maintenance window
-- 4. Test on development environment first
-- ============================================

-- Set your exchange rate here (1 USD = X VND)
SET @EXCHANGE_RATE = 25000;

-- ============================================
-- STEP 1: Backup current data (optional)
-- ============================================
CREATE TABLE IF NOT EXISTS Users_backup_vnd AS SELECT * FROM Users;
CREATE TABLE IF NOT EXISTS product_orders_backup_vnd AS SELECT * FROM product_orders;
CREATE TABLE IF NOT EXISTS Transactions_backup_vnd AS SELECT * FROM Transactions;

-- ============================================
-- STEP 2: Convert Users balance to USD
-- ============================================
UPDATE Users 
SET sodu = ROUND(sodu / @EXCHANGE_RATE, 2)
WHERE sodu IS NOT NULL;

-- Verify conversion
SELECT 
    'Users Balance Conversion' as table_name,
    COUNT(*) as total_users,
    MIN(sodu) as min_balance_usd,
    MAX(sodu) as max_balance_usd,
    AVG(sodu) as avg_balance_usd
FROM Users;

-- ============================================
-- STEP 3: Convert product_orders prices to USD
-- ============================================
UPDATE product_orders 
SET price = ROUND(price / @EXCHANGE_RATE, 2)
WHERE price IS NOT NULL;

-- Verify conversion
SELECT 
    'Product Orders Conversion' as table_name,
    COUNT(*) as total_orders,
    MIN(price) as min_price_usd,
    MAX(price) as max_price_usd,
    SUM(price) as total_revenue_usd
FROM product_orders;

-- ============================================
-- STEP 4: Convert Transactions amounts to USD
-- ============================================
UPDATE Transactions 
SET amount = ROUND(amount / @EXCHANGE_RATE, 2)
WHERE amount IS NOT NULL;

-- Verify conversion
SELECT 
    'Transactions Conversion' as table_name,
    COUNT(*) as total_transactions,
    SUM(amount) as total_amount_usd,
    type,
    COUNT(*) as count_by_type
FROM Transactions
GROUP BY type;

-- ============================================
-- STEP 5: Add currency column (optional)
-- ============================================
-- Add a currency field to track which currency is being used
ALTER TABLE Users 
ADD COLUMN IF NOT EXISTS currency VARCHAR(3) DEFAULT 'USD' AFTER sodu;

ALTER TABLE product_orders 
ADD COLUMN IF NOT EXISTS currency VARCHAR(3) DEFAULT 'USD' AFTER price;

ALTER TABLE Transactions 
ADD COLUMN IF NOT EXISTS currency VARCHAR(3) DEFAULT 'USD' AFTER amount;

-- ============================================
-- STEP 6: Update all records to USD
-- ============================================
UPDATE Users SET currency = 'USD' WHERE currency IS NULL OR currency = '';
UPDATE product_orders SET currency = 'USD' WHERE currency IS NULL OR currency = '';
UPDATE Transactions SET currency = 'USD' WHERE currency IS NULL OR currency = '';

-- ============================================
-- VERIFICATION QUERIES
-- ============================================

-- Check sample users
SELECT 
    id, 
    username, 
    sodu as balance_usd,
    ROUND(sodu * @EXCHANGE_RATE, 0) as balance_vnd_equivalent,
    currency
FROM Users 
LIMIT 10;

-- Check sample orders
SELECT 
    order_id,
    product_name,
    quantity,
    price as price_usd,
    ROUND(price * @EXCHANGE_RATE, 0) as price_vnd_equivalent,
    currency
FROM product_orders 
ORDER BY id DESC 
LIMIT 10;

-- Check sample transactions
SELECT 
    id,
    user_id,
    amount as amount_usd,
    ROUND(amount * @EXCHANGE_RATE, 0) as amount_vnd_equivalent,
    type,
    content,
    currency,
    created_at
FROM Transactions 
ORDER BY id DESC 
LIMIT 10;

-- ============================================
-- ROLLBACK SCRIPT (if needed)
-- ============================================
/*
-- Restore from backup tables
DROP TABLE IF EXISTS Users_rollback;
DROP TABLE IF EXISTS product_orders_rollback;
DROP TABLE IF EXISTS Transactions_rollback;

CREATE TABLE Users_rollback AS SELECT * FROM Users;
CREATE TABLE product_orders_rollback AS SELECT * FROM product_orders;
CREATE TABLE Transactions_rollback AS SELECT * FROM Transactions;

-- Restore original VND values
UPDATE Users u
INNER JOIN Users_backup_vnd b ON u.id = b.id
SET u.sodu = b.sodu, u.currency = 'VND';

UPDATE product_orders p
INNER JOIN product_orders_backup_vnd b ON p.id = b.id
SET p.price = b.price, p.currency = 'VND';

UPDATE Transactions t
INNER JOIN Transactions_backup_vnd b ON t.id = b.id
SET t.amount = b.amount, t.currency = 'VND';
*/

-- ============================================
-- CLEANUP (after verifying everything works)
-- ============================================
/*
-- Drop backup tables after 30 days of successful operation
DROP TABLE IF EXISTS Users_backup_vnd;
DROP TABLE IF EXISTS product_orders_backup_vnd;
DROP TABLE IF EXISTS Transactions_backup_vnd;
*/

-- ============================================
-- FINAL NOTE
-- ============================================
-- After running this script:
-- 1. Test the application thoroughly
-- 2. Verify all calculations are correct
-- 3. Check user balances match expected values
-- 4. Monitor for 7-30 days before dropping backup tables
-- 5. Update any reporting or analytics to use USD
-- ============================================