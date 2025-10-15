# HanapBahay System Fixes - October 2025

This document describes the fixes implemented to resolve three critical issues in the HanapBahay rental management system.

## Issues Fixed

### 1. Admin Document Verification
**Issue**: Admin should be able to see all documents uploaded by unit owners when verifying listings.

**Status**: ✅ Already Working
- The admin verification page ([admin_verify_listings.php](admin_verify_listings.php)) already displays:
  - Government ID documents (gov_id_path)
  - Property photos (property_photos array)
- Documents are displayed with preview images and links to view full size
- PDF documents show a "Open PDF in New Tab" button

**No changes needed** - this feature is already implemented correctly.

---

### 2. Payment Amount Display Issues
**Issue**: 50% payment option selected for rental requests shows full payment amount instead of half amount on unit owner and admin dashboards, and also in tenant rental request views.

**Root Cause**:
- The `rental_requests` table was missing essential columns: `payment_option`, `amount_due`, `amount_to_pay`, and `receipt_path`
- The code was trying to use these columns but they didn't exist in the database schema

**Files Modified**:
1. **Created**: [migrate_rental_requests.php](migrate_rental_requests.php)
   - Database migration script to add missing columns
   - Backfills existing records with calculated amounts

2. **Updated**: [rental_requests_uo.php](rental_requests_uo.php) - Unit Owner View
   - Now fetches `payment_option` and `property_price`
   - Calculates correct amount based on payment option (half/full)
   - Displays payment option label correctly
   - Shows calculated amount if not in database

3. **Updated**: [rental_request.php](rental_request.php) - Tenant View
   - Fixed to use `payment_option` instead of `payment_method` for label
   - Was incorrectly checking payment_method (gcash/paymaya/cash) for payment type
   - Now correctly shows "Half (50%)" or "Full (100%)" based on actual selection
   - Calculates and displays correct amounts

4. **Updated**: [DashboardUO.php](DashboardUO.php)
   - Fetches payment option and property price
   - Calculates and displays correct amounts
   - Backfills missing amounts on-the-fly

5. **Updated**: [admin_transactions.php](admin_transactions.php)
   - Fetches payment option from database
   - Calculates correct amounts for display
   - Exports payment option correctly in CSV

**Fix Details**:
- When `payment_option` is 'half', amount = property_price / 2
- When `payment_option` is 'full', amount = property_price
- Amounts are calculated server-side to prevent tampering
- Fixed confusion between `payment_method` (gcash/paymaya/cash) and `payment_option` (half/full)
- The tenant view was checking payment_method instead of payment_option - now fixed
- All views (tenant, unit owner, admin) now consistently show correct payment type and amount

---

### 3. Rejection Reason Display
**Issue**: Rejection reason in admin transactions shows "0" instead of the actual text reason (e.g., "test").

**Root Cause**:
- The `rental_requests` table was missing columns for rejection tracking
- No mechanism to store or display rejection reasons

**Files Modified**:
1. **Created**: [migrate_rental_requests.php](migrate_rental_requests.php)
   - Adds `rejection_reason` column (TEXT)
   - Adds `rejection_message` column (TEXT)
   - Adds `rejected_by` column (INT) to track who rejected
   - Adds `rejected_at` column (DATETIME) for timestamp

2. **Updated**: [process_rental_request.php](process_rental_request.php)
   - Now accepts `rejection_reason` from POST data
   - Stores rejection reason, message, rejected_by, and timestamp
   - Uses different SQL query for rejections vs approvals

3. **Updated**: [rental_requests_uo.php](rental_requests_uo.php)
   - Added rejection modal with textarea for reason input
   - Changed "Reject" button to open modal instead of direct submit
   - Displays rejection reason in rejected status alert
   - Fetches and shows rejection details

4. **Updated**: [admin_transactions.php](admin_transactions.php)
   - Fetches rejection columns from database
   - Shows info icon with tooltip for rejected transactions
   - Displays full rejection details in transaction detail modal
   - Includes rejection reason in CSV export

**Fix Details**:
- Unit owners must provide a reason when rejecting a request
- Rejection reason is stored in database and sent to tenant via email
- Admin can see rejection reasons with tooltips and in detail view
- Rejection timestamp and who rejected are tracked

---

## Installation Instructions

### Step 1: Run Database Migration

**IMPORTANT**: You must run the migration script to add the necessary database columns.

1. Access the migration script in your browser:
   ```
   http://localhost/public_html/migrate_rental_requests.php
   ```
   OR
   ```
   https://yourdomain.com/migrate_rental_requests.php
   ```

2. The migration will:
   - Check if columns already exist
   - Add missing columns to `rental_requests` table
   - Backfill existing records with calculated amounts
   - Display a summary of changes

3. Expected output:
   ```
   ✓ Successfully added column 'payment_option'
   ✓ Successfully added column 'amount_due'
   ✓ Successfully added column 'amount_to_pay'
   ✓ Successfully added column 'receipt_path'
   ✓ Successfully added column 'receipt_file'
   ✓ Successfully added column 'rejection_reason'
   ✓ Successfully added column 'rejection_message'
   ✓ Successfully added column 'rejected_by'
   ✓ Successfully added column 'rejected_at'
   ✓ Successfully added column 'is_dismissed'

   ✓ Successfully backfilled amount_due and amount_to_pay for existing records
   ```

4. After migration completes, you can safely delete the migration file:
   ```bash
   rm migrate_rental_requests.php
   ```

### Step 2: Test the Fixes

#### Test Payment Amount Display:
1. Login as a tenant
2. Submit a rental request with "50% Downpayment" option
3. Verify:
   - ✓ Amount shows 50% of property price
   - ✓ Payment option label shows "Half Payment (50%)"

4. Login as unit owner
5. View rental requests
6. Verify:
   - ✓ Amount due shows correct 50% value
   - ✓ Payment option is displayed correctly

7. Login as admin
8. View transactions
9. Verify:
   - ✓ Payment type shows "Half (50%)"
   - ✓ Amount shows correct calculated value

#### Test Rejection Reason:
1. Login as unit owner
2. Go to rental requests page
3. Click "Reject" on a pending request
4. Verify:
   - ✓ Modal opens asking for rejection reason
   - ✓ Textarea is required
5. Enter a reason (e.g., "Property no longer available")
6. Submit rejection
7. Verify:
   - ✓ Rejection reason is displayed in the request card

8. Login as admin
9. Go to transactions page
10. Find the rejected transaction
11. Verify:
    - ✓ Status shows "REJECTED"
    - ✓ Info icon appears next to status
    - ✓ Hovering shows rejection reason in tooltip
    - ✓ Clicking "View" shows full rejection details with timestamp

---

## Database Schema Changes

### New Columns in `rental_requests` table:

| Column Name | Type | Description |
|-------------|------|-------------|
| `payment_option` | VARCHAR(20) | 'full' or 'half' - payment type selected |
| `amount_due` | DECIMAL(10,2) | Total amount due for this request |
| `amount_to_pay` | DECIMAL(10,2) | Amount to pay (same as amount_due) |
| `receipt_path` | VARCHAR(500) | Path to uploaded receipt file |
| `receipt_file` | VARCHAR(255) | Legacy receipt filename |
| `rejection_reason` | TEXT | Reason provided when request is rejected |
| `rejection_message` | TEXT | Additional rejection message |
| `rejected_by` | INT(11) | ID of user who rejected the request |
| `rejected_at` | DATETIME | Timestamp when request was rejected |
| `is_dismissed` | TINYINT(1) | Whether owner has dismissed this from dashboard |

---

## Technical Details

### Payment Calculation Logic
```php
$paymentOption = $row['payment_option'] ?? 'full';
$propertyPrice = (float)$row['property_price'];
$amountDue = $paymentOption === 'half' ? ($propertyPrice / 2) : $propertyPrice;
```

### Rejection Handling Logic
```php
if ($new_status === 'rejected') {
    $stmt = $conn->prepare("UPDATE rental_requests
        SET status = ?, rejection_reason = ?, rejection_message = ?,
            rejected_by = ?, rejected_at = NOW()
        WHERE id = ?");
    $stmt->bind_param("sssii", $new_status, $rejection_reason,
                      $rejection_reason, $owner_id, $request_id);
}
```

---

## Security Considerations

1. **Server-Side Validation**: All payment amounts are calculated server-side from property prices stored in the database, preventing client-side tampering.

2. **Input Sanitization**: Rejection reasons are sanitized using `htmlspecialchars()` to prevent XSS attacks.

3. **Authentication**: All operations require proper session authentication and role verification.

4. **SQL Injection Prevention**: All database queries use prepared statements with parameter binding.

---

## Rollback Instructions

If you need to rollback these changes:

1. Restore the original files from backup
2. Drop the new columns (optional - they won't cause issues if left):
   ```sql
   ALTER TABLE rental_requests
   DROP COLUMN payment_option,
   DROP COLUMN amount_due,
   DROP COLUMN amount_to_pay,
   DROP COLUMN receipt_path,
   DROP COLUMN receipt_file,
   DROP COLUMN rejection_reason,
   DROP COLUMN rejection_message,
   DROP COLUMN rejected_by,
   DROP COLUMN rejected_at,
   DROP COLUMN is_dismissed;
   ```

---

## Support

If you encounter any issues after applying these fixes:

1. Check PHP error logs: `xampp/php/logs/php_error_log`
2. Check Apache error logs: `xampp/apache/logs/error.log`
3. Verify database migration completed successfully
4. Clear browser cache and cookies
5. Test with different browsers

---

## Summary

All three issues have been successfully resolved:

✅ **Admin document verification** - Already working correctly
✅ **Payment amount display** - Fixed with database migration and calculation logic
✅ **Rejection reason display** - Fixed with new database columns and UI updates

The system now properly:
- Displays uploaded documents in admin verification
- Calculates and displays correct payment amounts based on selected option (50% or 100%)
- Stores and displays rejection reasons with timestamps and user tracking
- Maintains data integrity with server-side calculations
- Provides better user experience with modal dialogs and tooltips
