# Known Issues & Observations

## 1. Local PHP Upload Limit vs Code Validation
- **Issue**: Your local WAMP server has `upload_max_filesize` set to `2M`, but the Laravel code validation allows up to 5 MB (`max:5120`).
- **Impact**: If you test a 3MB file locally, PHP will block it before it reaches the 5MB Laravel validation. The system handles this gracefully by showing a fallback error ("Please upload a file. If you selected a file, it might be too large for the server to process.") instead of crashing.
- **Production Note**: This is **NOT** an issue in your production server. As seen in your `Dockerfile`, production sets `upload_max_filesize = 1000M` and `post_max_size = 1000M`, which means production will successfully rely purely on the 5 MB Laravel code validation. 

## 2. Potential Memory Exhaustion on Massive Files
- **Issue**: PHP (`PhpSpreadsheet`) consumes significant RAM when reading Excel files.
- **Resolution**: A hard limit of `MAX_IMPORT_ROWS = 1000` was enforced in `ProductsImport.php` to prevent fatal memory exhaustion errors and timeouts. If a user needs to upload more, they must split it into multiple files.

## 3. Previously Fixed Issues (For Record)
- **XSS Vulnerability**: The skipped rows error messages were previously vulnerable to Cross-Site Scripting (XSS) if a user uploaded a file containing HTML/JavaScript in the product name. This was fixed by using strict jQuery DOM building (`.text()`).
- **Array Access Bug**: A fatal error (`Attempt to read property "category_id" on array`) occurred during sub-category lookup. It was fixed by properly accessing the cached data as an array instead of an object.
