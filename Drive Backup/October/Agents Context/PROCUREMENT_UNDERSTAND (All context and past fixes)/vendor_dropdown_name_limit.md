# Custom Feature: Preferred Vendor Dropdown Name Truncation (35-Char Limit)

> [!NOTE]
> **Status:** Custom In-House Feature (Testing / Experimental)  
> **Origin:** Custom PMS Enhancement — Yeh native Worksuite ka feature nahi hai, hamara apna custom feature hai jo test phase mein hai.  
> **Date Added:** 2026-10-17  
> **Author:** PMS Engineering Team

---

## 1. Problem Statement & Background (Kyun Banaya Gaya?)

Worksuite ke `/account/products` create aur edit forms (`products/ajax/create.blade.php` aur `products/ajax/edit.blade.php`) par **"Preferred Vendor"** dropdown ka menu apne input column (`col-lg-4`, ~300px) se bahaar daayen taraf bhaag raha tha.

### Root Cause:
1. Bootstrap-Select (`v1.13.18`) library ki CSS rule `.bootstrap-select .dropdown-menu` par `min-width: 100%` laga hai lekin **koi `max-width` limit nahi hai** (`max-width: none`).
2. Dropdown options par `white-space: nowrap` hota hai jis ki wajah se text agli line par wrap nahi hota.
3. Jab database mein lambay vendor names enter hotay hain (maslan: `Apex Industrial Solutions Updated (TEST-VND-1790581419)` jo ke 55 characters lamba hai), toh dropdown menu 440px+ tak stretch ho kar aglay columns ko overlap kar leta tha.

---

## 2. Solution Implemented (Hamara Solution)

Frontend par option display label ko Laravel ke helper `\Illuminate\Support\Str::limit($vendor->vendor_name, 35)` ke zariye **35 characters** par limit kar diya gaya hai, jabke vendor code parenthesis mein as-is barkarar rehta hai.

Is se:
- Dropdown menu ka layout apne 300px `col-lg-4` column ke andar rehta hai aur bahaar nahi nikalta.
- Database ka actual vendor record bilkul safe rehta hai (koi data modify nahi hota).
- Form submission par exact `vendor->id` hi backend ko pass hoti hai.

---

## 3. File Locations & Exact Code Changes

### File 1: `resources/views/products/ajax/create.blade.php`
- **Location:** Line ~176–185

```blade
<!-- BEFORE (Purana Code - Text bahar nikalta tha) -->
<select class="form-control select-picker" name="preferred_vendor_id" id="preferred_vendor_id" data-live-search="true">
    <option value="">-- Select Preferred Vendor --</option>
    @if(isset($vendors))
        @foreach ($vendors as $vendor)
            <option value="{{ $vendor->id }}">{{ $vendor->vendor_name }} ({{ $vendor->vendor_code ?: 'VEND-'.$vendor->id }})</option>
        @endforeach
    @endif
</select>

<!-- AFTER (Naya Code - 35 Characters Limit) -->
<select class="form-control select-picker" name="preferred_vendor_id" id="preferred_vendor_id" data-live-search="true">
    <option value="">-- Select Preferred Vendor --</option>
    @if(isset($vendors))
        @foreach ($vendors as $vendor)
            <option value="{{ $vendor->id }}">
                {{ \Illuminate\Support\Str::limit($vendor->vendor_name, 35) }} ({{ $vendor->vendor_code ?: 'VEND-'.$vendor->id }})
            </option>
        @endforeach
    @endif
</select>
```

---

### File 2: `resources/views/products/ajax/edit.blade.php`
- **Location:** Line ~173–182

```blade
<!-- BEFORE (Purana Code) -->
<select class="form-control select-picker" name="preferred_vendor_id" id="preferred_vendor_id" data-live-search="true">
    <option value="">-- Select Preferred Vendor --</option>
    @if(isset($vendors))
        @foreach ($vendors as $vendor)
            <option value="{{ $vendor->id }}" @if($vendor->id == $product->preferred_vendor_id) selected @endif>{{ $vendor->vendor_name }} ({{ $vendor->vendor_code ?: 'VEND-'.$vendor->id }})</option>
        @endforeach
    @endif
</select>

<!-- AFTER (Naya Code - 35 Characters Limit with Selected Logic Preserved) -->
<select class="form-control select-picker" name="preferred_vendor_id" id="preferred_vendor_id" data-live-search="true">
    <option value="">-- Select Preferred Vendor --</option>
    @if(isset($vendors))
        @foreach ($vendors as $vendor)
            <option value="{{ $vendor->id }}" @if($vendor->id == $product->preferred_vendor_id) selected @endif>
                {{ \Illuminate\Support\Str::limit($vendor->vendor_name, 35) }} ({{ $vendor->vendor_code ?: 'VEND-'.$vendor->id }})
            </option>
        @endforeach
    @endif
</select>
```

---

## 4. Testing & Verification Checklist

- [x] **Product Create Page (`/account/products/create`):** Dropdown menu opens cleanly without overflowing adjacent form columns.
- [x] **Product Edit Page (`/account/products/{id}/edit`):** Selected preferred vendor is correctly highlighted and maintained.
- [x] **Search Filter (`data-live-search="true"`):** User can still search for vendors via the live search box.
- [x] **Form Save / Update:** Selected vendor ID is saved in database column `products.preferred_vendor_id` without any issue.
