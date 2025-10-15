# Security Fix - Rejected Listings Visibility

## ⚠️ Critical Security Issue - FIXED

**Issue**: Rejected property listings were being displayed to the public on the homepage, browse listings page, and accessible via direct URL. This is a **data leak and security vulnerability**.

**Severity**: HIGH

**Impact**:
- Rejected listings (which should be private to unit owners) were visible to all users
- Tenants could view, browse, and potentially attempt to rent rejected properties
- Unit owners' rejected submissions were publicly exposed
- Undermines the admin verification system

---

## Root Cause

The public-facing pages were **only checking** `is_archived = 0` but **NOT checking** the verification status (`is_verified` and `verification_status`). This meant:

- Approved listings: `is_verified = 1` → ✅ Should be shown
- Pending listings: `is_verified = 0` → ❌ Should NOT be shown
- Rejected listings: `is_verified = -1` → ❌ Should NOT be shown

**The queries were showing ALL three categories** instead of just approved listings.

---

## Files Fixed

### 1. [index.php](index.php) - Homepage Featured Listings
**Before** (Line 42-46):
```php
$fsql = "SELECT id, title, address, price, capacity
         FROM tblistings
         WHERE is_archived = 0
         ORDER BY id DESC
         LIMIT 6";
```

**After** (Line 42-48):
```php
$fsql = "SELECT id, title, address, price, capacity
         FROM tblistings
         WHERE is_archived = 0
           AND is_verified = 1
           AND (verification_status IS NULL OR verification_status = 'approved')
         ORDER BY id DESC
         LIMIT 6";
```

**Fix**: Now only shows approved (`is_verified = 1`) listings.

---

### 2. [browse_listings.php](browse_listings.php) - Browse/Search Page
**Before** (Line 26):
```php
$where = ["is_archived = 0"];
```

**After** (Line 26-30):
```php
$where = [
  "is_archived = 0",
  "is_verified = 1",
  "(verification_status IS NULL OR verification_status = 'approved')"
];
```

**Fix**: Added verification checks to the WHERE clause that filters all listing queries.

---

### 3. [listing_details.php](listing_details.php) - Individual Listing Page
**Before** (Line 7-23):
```php
$stmt = $conn->prepare("
  SELECT l.id, l.title, l.description, l.address, l.price, l.capacity, l.is_archived,
         a.first_name, a.last_name
  FROM tblistings l
  LEFT JOIN tbadmin a ON a.id = l.owner_id
  WHERE l.id = ?
  LIMIT 1
");
// ...
if (!$listing || (int)$listing['is_archived'] === 1) {
  header("Location: browse_listings.php"); exit();
}
```

**After** (Line 8-29):
```php
$stmt = $conn->prepare("
  SELECT l.id, l.title, l.description, l.address, l.price, l.capacity, l.is_archived,
         l.is_verified, l.verification_status,
         a.first_name, a.last_name
  FROM tblistings l
  LEFT JOIN tbadmin a ON a.id = l.owner_id
  WHERE l.id = ?
  LIMIT 1
");
// ...
// Reject access if listing is archived, not verified, or rejected
if (!$listing ||
    (int)$listing['is_archived'] === 1 ||
    (int)$listing['is_verified'] !== 1 ||
    ((isset($listing['verification_status']) && $listing['verification_status'] === 'rejected'))) {
  header("Location: browse_listings.php"); exit();
}
```

**Fix**: Now checks verification status and blocks access to non-approved listings, even if accessed directly by URL.

---

## Verification Status Logic

The system uses TWO fields for verification:

1. **`is_verified`** (INTEGER):
   - `1` = Approved ✅
   - `0` = Pending ⏳
   - `-1` = Rejected ❌

2. **`verification_status`** (VARCHAR):
   - `'approved'` = Approved ✅
   - `'pending'` = Pending ⏳
   - `'rejected'` = Rejected ❌
   - `NULL` = Legacy (use is_verified)

**Safe Query Pattern**:
```sql
WHERE is_archived = 0
  AND is_verified = 1
  AND (verification_status IS NULL OR verification_status = 'approved')
```

This ensures:
- ✅ Shows listings with `is_verified = 1` and no status
- ✅ Shows listings with `is_verified = 1` and `verification_status = 'approved'`
- ❌ Blocks listings with `is_verified = -1` (rejected)
- ❌ Blocks listings with `is_verified = 0` (pending)
- ❌ Blocks listings with `verification_status = 'rejected'`

---

## Security Implications

### What Was Exposed:
1. **Rejected Listings** - Unit owners' failed submissions
2. **Pending Listings** - Unverified properties waiting for admin approval
3. **Private Information** - Addresses, prices, descriptions of non-approved properties

### What Is Now Protected:
1. ✅ **Only approved listings** are visible to the public
2. ✅ **Rejected listings** are hidden from all public pages
3. ✅ **Pending listings** are hidden until admin approves
4. ✅ **Direct URL access** is blocked for non-approved listings
5. ✅ **Search results** only include approved listings

---

## Testing Instructions

### Test 1: Homepage
1. Navigate to `http://localhost/public_html/` or `http://localhost/public_html/index.php`
2. ✅ Verify: Only approved listings appear in "Featured Listings"
3. ❌ Verify: No rejected or pending listings are shown

### Test 2: Browse Listings
1. Navigate to `http://localhost/public_html/browse_listings.php`
2. ✅ Verify: Only approved listings appear in search results
3. Try searching for a rejected listing by title/address
4. ❌ Verify: Rejected listing does NOT appear in results

### Test 3: Direct URL Access
1. Get the ID of a rejected listing (e.g., ID 28 from the screenshot)
2. Try to access: `http://localhost/public_html/listing_details.php?id=28`
3. ✅ Verify: Redirects to browse_listings.php
4. ❌ Verify: Rejected listing details are NOT accessible

### Test 4: Verification
1. Login as admin
2. Go to admin_verify_listings.php
3. Reject a listing with a reason
4. Logout and check homepage/browse
5. ❌ Verify: The rejected listing is NOT visible

---

## Related Security Considerations

### Other Areas to Review:
- ✅ **Property Details API** - Check if any API endpoints expose rejected listings
- ✅ **Search/Filter** - Ensure all search queries include verification checks
- ✅ **RSS/Feeds** - If implemented, ensure feeds only include approved listings
- ✅ **Sitemaps** - If generated, exclude non-approved listings

### Admin/Owner Access:
- ✅ **Unit Owners** - Can see their own rejected listings in their dashboard
- ✅ **Admins** - Can see all listings (pending, approved, rejected) in admin panel
- ❌ **Tenants/Public** - Can ONLY see approved listings

---

## Rollback Instructions

If you need to rollback (NOT RECOMMENDED for security):

### Rollback index.php:
```php
$fsql = "SELECT id, title, address, price, capacity
         FROM tblistings
         WHERE is_archived = 0
         ORDER BY id DESC
         LIMIT 6";
```

### Rollback browse_listings.php:
```php
$where = ["is_archived = 0"];
```

### Rollback listing_details.php:
```php
if (!$listing || (int)$listing['is_archived'] === 1) {
  header("Location: browse_listings.php"); exit();
}
```

**WARNING**: Rolling back will re-expose the security vulnerability!

---

## Summary

✅ **Fixed**: Rejected and pending listings are now completely hidden from public view
✅ **Secured**: Direct URL access to non-approved listings is blocked
✅ **Protected**: Unit owner's private/rejected submissions are no longer exposed
✅ **Verified**: Admin verification system now properly controls public visibility

**Impact**: This fix prevents unauthorized access to non-approved listing data and ensures the admin verification workflow functions as intended.

**Priority**: Deploy immediately to production to close this security gap.
