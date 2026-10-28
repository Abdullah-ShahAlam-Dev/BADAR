# PR Quick Add Product & Dynamic Item Row Reference Archive

> **Note:** This file preserves the code snippets, modal integration, Controller lookup queries, CSS styling, and JavaScript handlers for the **"Add Product If Not Exist / Quick Add Product Modal"** and **Dynamic Item Addition** previously embedded in the Purchase Requisition (`PR`) create view.
>
> If this feature needs to be moved to **Demand Request (DR)**, an **Employee Portal**, or any other module, refer to this document for the exact templates and scripts.

---

## 1. Controller Data Queries (`PurchaseRequisitionController.php::create()`)

If loading the Quick Add Product modal or dynamic product selection, the following data needs to be fetched in the controller:

```php
// Active products list with unit
$this->products    = \App\Models\Product::where('company_id', company()->id)
    ->with('unit')
    ->orderBy('name')
    ->get();
$this->unitTypes   = \App\Models\UnitType::all();
$this->userDeptId  = user()->employeeDetail->department_id ?? null;

// Lookups required for Quick Add Product Modal
$this->categories    = \App\Models\ProductCategory::all();
$this->subCategories = \App\Models\ProductSubCategory::all();
$this->unit_types    = \App\Models\UnitType::all();
$this->warehouses    = \Modules\Inventory\Entities\InventoryWarehouse::all();
$this->brands        = \App\Models\ProductBrand::orderBy('brand_name')->get();
$this->vendors       = \Modules\WorkOrder\Entities\Vendor::where('company_id', company()->id)
    ->where('status', 'active')
    ->orderBy('vendor_name')
    ->get();
$this->taxes         = \App\Models\Tax::where('company_id', company()->id)->get();
```

---

## 2. Scoped Dropdown Styling (`<style>`)

Compact styling for Bootstrap Select dropdown items to match Worksuite grid:

```html
<style>
    /* 1. Dropdown button ke 100% width ke barabar rahe */
    .item-row .bootstrap-select .dropdown-menu {
        max-width: 100% !important;
        width: 100% !important;
    }

    /* 2. 24px default padding ko compact karke 10px karna */
    .item-row .bootstrap-select .dropdown-menu li a.dropdown-item {
        padding: 4px 10px !important;
    }

    /* 3. Worksuite ki redundant 20px padding khatam karna */
    .item-row .bootstrap-select .dropdown-menu li a span.text {
        padding-right: 0 !important;
    }
</style>
```

---

## 3. Blade Modal Include

Place right before `@push('scripts')`:

```blade
@include('procurement::pr.quick_add_product_modal')
```

*(Modal file path: `Modules/Procurement/Resources/views/pr/quick_add_product_modal.blade.php`)*

---

## 4. Dynamic Item Row Template (`HTML / JS`)

Used when appending dynamic rows with an embedded **"Add product if Not exist"** button:

```javascript
var rowIndex = 1;

$('#addItemRowBtn').click(function () {
    var currentOptions = $('select.product-select').first().html();
    var newRow = `
        <div class="item-row bg-white rounded border p-2 mb-2" data-index="${rowIndex}">
            <div class="row align-items-center mx-0">
                <div class="col-md-6 px-1 mb-2 mb-md-0">
                    <label class="d-md-none f-12 text-dark-grey font-weight-bold mb-1">Product <span class="text-danger">*</span></label>
                    <select class="form-control height-35 f-13 product-select select-picker w-100" data-live-search="true" data-size="8">
                        ${currentOptions}
                    </select>
                    <input type="hidden" name="items[${rowIndex}][product_id]" class="product-id-input" value="">
                    <input type="hidden" name="items[${rowIndex}][item_name]" class="item-name-input" value="">
                    @if(in_array('admin', user_roles()) || user()->permission('add_product') != 'none')
                        <div class="mt-1">
                            <button type="button" class="btn btn-xs btn-outline-success add-product-from-row-btn py-0 px-2 rounded" style="font-size: 11px; height: 24px; line-height: 22px;">
                                <i class="bi bi-plus mr-1"></i>Add product if Not exist
                            </button>
                        </div>
                    @endif
                </div>
                <div class="col-md-3 px-1 mb-2 mb-md-0">
                    <label class="d-md-none f-12 text-dark-grey font-weight-bold mb-1">Product Remarks</label>
                    <textarea name="items[${rowIndex}][item_description]" class="form-control f-13" rows="2" placeholder="Specifications, purpose, or remarks"></textarea>
                </div>
                <div class="col-md-1 px-1 mb-2 mb-md-0">
                    <label class="d-md-none f-12 text-dark-grey font-weight-bold mb-1">Qty <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0.01" name="items[${rowIndex}][quantity]" class="form-control height-35 f-13 qty-input text-right" value="1.00" required>
                </div>
                <div class="col-md-1 px-1 mb-2 mb-md-0">
                    <label class="d-md-none f-12 text-dark-grey font-weight-bold mb-1">Unit</label>
                    <input type="text" name="items[${rowIndex}][unit]" class="form-control height-35 f-13 unit-input" value="Pcs" placeholder="Pcs, Kg, Box">
                    <input type="hidden" name="items[${rowIndex}][estimated_unit_price]" class="unit-price-input" value="0.00">
                </div>
                <div class="col-md-1 px-1 mb-2 mb-md-0">
                    <label class="d-md-none f-12 text-dark-grey font-weight-bold mb-1">Est. Total</label>
                    <div class="d-flex align-items-center">
                        <input type="text" class="form-control height-35 f-13 row-total-input text-right font-weight-bold bg-light flex-grow-1" value="0.00" readonly>
                        <button type="button" class="btn btn-sm text-danger remove-row-btn p-0 ml-1" title="Remove item">
                            <i class="bi bi-trash f-16"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    var $appendedRow = $(newRow);
    $('#itemsTableBody').append($appendedRow);
    $appendedRow.find('.select-picker').selectpicker();
    rowIndex++;
    calculateTotals();
});
```

---

## 5. JavaScript Product Selection & Quick Add Modal Handlers

```javascript
var $activeTargetRow = null;

// Handle product selection from dropdown
$(document).on('change', 'select.product-select', function () {
    var row = $(this).closest('.item-row');
    var selected = $(this).find(':selected');
    var productId = $(this).val();

    if (productId) {
        var prodName = selected.data('name') || selected.text().trim().replace(/\s*\([^)]*\)$/, '');
        var prodPrice = selected.data('price') !== undefined ? selected.data('price') : (selected.data('rate') || 0);
        var prodUnit = selected.data('unit') || 'Pcs';

        row.find('.product-id-input').val(productId);
        row.find('.item-name-input').val(prodName);
        row.find('.unit-price-input').val(prodPrice);
        row.find('.unit-input').val(prodUnit);
    } else {
        row.find('.product-id-input').val('');
        row.find('.item-name-input').val('');
    }
    calculateTotals();
});

// ── Open Quick Add Product Modal Helper ─────────────────────────────────
function openQuickAddProductModal() {
    if ($('#quickAddProductModal').parent()[0] !== document.body) {
        $('#quickAddProductModal').appendTo('body');
    }
    var $form = $('#quick-add-product-form');
    if ($form.length) {
        $form[0].reset();
        $('#quick_minimum_stock').val(0);
        $('#quick_product_price').val(0);
        $('#quickAddProductModal .select-picker').val('').selectpicker('refresh');
        var defaultUnit = $('#quick_unit_type option').filter(function () {
            return $(this).text().trim().toLowerCase() === 'pcs';
        }).val();
        if (defaultUnit) {
            $('#quick_unit_type').val(defaultUnit).selectpicker('refresh');
        }
    }
    $('#quickAddProductModal').modal('show');
}

// Click from row button
$(document).on('click', '.add-product-from-row-btn', function (e) {
    e.preventDefault();
    $activeTargetRow = $(this).closest('.item-row');
    openQuickAddProductModal();
});

// Click from header button
$('#addQuickProductHeaderBtn').click(function () {
    $activeTargetRow = $('.item-row').filter(function () {
        return !$(this).find('.product-id-input').val() && !$(this).find('select.product-select').val();
    }).first();

    if (!$activeTargetRow.length) {
        $activeTargetRow = $('.item-row').last();
    }
    openQuickAddProductModal();
});

// Reset form and errors when modal closes
$('#quickAddProductModal').on('hidden.bs.modal', function () {
    var $form = $('#quick-add-product-form');
    if ($form.length) {
        $form[0].reset();
        $form.find('.is-invalid').removeClass('is-invalid');
        $form.find('.invalid-feedback').remove();
        $('#quickAddProductModal .select-picker').val('').selectpicker('refresh');
    }
});

// Submit Quick Add Product Form via AJAX
$('#save-quick-product-btn').click(function () {
    var $form = $('#quick-add-product-form');

    $.easyAjax({
        url: "{{ route('products.store') }}",
        container: '#quick-add-product-form',
        type: 'POST',
        disableButton: true,
        buttonSelector: '#save-quick-product-btn',
        data: $form.serialize(),
        success: function (response) {
            if (response.status === 'success') {
                $('#quickAddProductModal').modal('hide');
                $form[0].reset();

                // Refresh products list for all dropdowns
                $.easyAjax({
                    url: "{{ route('products.options') }}",
                    type: "GET",
                    success: function (optionsResponse) {
                        var optionsHtml = '<option value="">-- Choose Existing Product --</option>' + optionsResponse.products;

                        $('select.product-select').each(function () {
                            var currentVal = $(this).val();
                            $(this).html(optionsHtml);
                            if (currentVal) {
                                $(this).val(currentVal);
                            }
                            if ($(this).hasClass('select-picker')) {
                                $(this).selectpicker('refresh');
                            }
                        });

                        // Auto-select newly created product in active target row
                        if (response && response.productID) {
                            if (!$activeTargetRow || !$activeTargetRow.length || !$.contains(document, $activeTargetRow[0])) {
                                $activeTargetRow = $('.item-row').filter(function () {
                                    return !$(this).find('.product-id-input').val() && !$(this).find('select.product-select').val();
                                }).first();
                            }

                            if ($activeTargetRow && $activeTargetRow.length) {
                                var $sel = $activeTargetRow.find('select.product-select');
                                $sel.val(response.productID);
                                if ($sel.hasClass('select-picker')) {
                                    $sel.selectpicker('refresh');
                                }
                                $sel.trigger('change');
                            }
                        }
                        calculateTotals();
                    }
                });
            }
        }
    });
});
```
