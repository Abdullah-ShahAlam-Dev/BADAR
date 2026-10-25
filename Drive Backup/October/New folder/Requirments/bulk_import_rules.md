---
description: "Rules for Bulk Import/Export Features and General Security"
---

# Bulk Import & Export Guidelines

1. **Security - Strict DOM Building (XSS Prevention)**
   - NEVER concatenate user-provided text directly into HTML strings in JavaScript.
   - ALWAYS build DOM elements using jQuery's `.text()` method (e.g., `$('<li>').text(e)`) before appending them to the DOM.

2. **Security - Backend Exceptions**
   - When throwing Exceptions whose messages will be rendered as HTML in SweetAlert, ALWAYS wrap variables containing user input (like column headers or cell values) in `htmlspecialchars()`.

3. **Performance & Row Limits**
   - Bulk imports MUST enforce a hard row limit (e.g., `MAX_IMPORT_ROWS = 1000`) to prevent memory exhaustion and execution timeouts.
   - The validation for this limit should occur *before* processing any rows to save resources.

4. **Template Sheet Structure**
   - Excel templates should maintain the established 3-sheet order: `Instructions` (Active by default), `Products` (The main data entry template), and `Lists` (Hidden, protected sheet containing data validation ranges).

5. **Upload Size Validation**
   - Always intercept PHP's `post_max_size` violations in the controller with a graceful fallback message instead of letting the application crash or return a generic "File is required" error.
