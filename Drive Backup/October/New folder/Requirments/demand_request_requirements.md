# Procurement and Inventory Management Workflow – Demand Request

## 1. Objective

The objective is to develop an integrated Procurement and Inventory Management workflow in which employees can raise Demand Requests for required items, obtain HOD approval, and forward approved requests to the Store Department for fulfillment. If the requested items are unavailable in the store, the Store Department will initiate the Purchase Request process.

---

## 2. Demand Request Module

The employee will create a Demand Request through the system. The following fields and functionalities are required.

| Field | Requirement |
|---|---|
| Employee Name | Automatically populated from the logged-in user's profile. |
| Warehouse | User will select the required warehouse from the available list. |
| Department | User will select the relevant department. |
| Document Description | User will enter the purpose or description of the demand. |
| Segment | User will select the relevant segment. |
| Product | User will select the required product from the Product Master. |
| Product Remarks | User can enter specific remarks for each product. |
| Quantity | User will enter the required quantity for each product. |
| Available Stock | The system will display the current available quantity of each selected product in the selected warehouse. |
| Reference Document | User can attach a supporting or reference document, if applicable. This field will be optional. |

---

## 3. Demand Request Submission and Approval Workflow

### Step 1: Employee Creates Demand Request

Enters the required details, selects products and quantities, checks available stock, and optionally attaches reference documents.

### Step 2: HOD Approval

The request is forwarded to the relevant Head of Department for approval or rejection.

### Step 3: Store Department Review

After HOD approval, the request is forwarded to the relevant Store/Warehouse for stock verification and fulfillment.

- **Stock Available:** Store issues the requested items, updates inventory, and completes the process.
- **Stock Unavailable:** Store initiates a Purchase Request for the unavailable items through the Procurement Module.

---

## 4. HOD Approval Requirements

- Once the employee submits the Demand Request, it must be forwarded to the relevant HOD.
- The HOD must be able to review all request details, including products, quantities, department, warehouse, and remarks.
- The HOD must be able to approve or reject the request.
- Only approved requests should be forwarded to the Store Department.
- The system must maintain the approval status and record of the approving user.

---

## 5. Store Department Requirements

After receiving an approved Demand Request, the Store Department must:

- Review the requested products and quantities.
- Verify actual available stock in the selected warehouse.
- Issue the items if sufficient stock is available.
- Update inventory automatically after issuing the items.
- Mark the Demand Request as completed once all requested items have been issued.
- If an item is unavailable, initiate a Purchase Request for the required quantity.

---

## 6. Purchase Request Workflow

If the Store Department does not have sufficient stock of a requested item, the system must allow the Store user to create a Purchase Request directly from the approved Demand Request.

The Purchase Request should:

- Automatically retrieve the relevant Demand Request reference number.
- Retrieve the product details, required quantity, remarks, department, segment, and warehouse where applicable.
- Allow the Store user to specify the quantity required for purchase.
- Maintain a link between the original Demand Request and the Purchase Request.
- Forward the Purchase Request into the defined Procurement approval and purchasing workflow.

---

## 7. Important System Controls

- Available stock must be displayed against each product based on the selected warehouse.
- Inventory quantities must update when items are issued.
- The system must prevent unauthorized users from approving requests or issuing stock.
- All requests must have unique document numbers and trackable statuses.
- The system must maintain a complete audit trail of submissions, approvals, rejections, stock issuance, and Purchase Request creation.
- The system must support multiple products within a single Demand Request.

---

## 8. Suggested Document Statuses

| Status | Description |
|---|---|
| Draft | Demand Request is being prepared. |
| Pending HOD Approval | Submitted and awaiting HOD decision. |
| Rejected | Rejected by the HOD. |
| Pending Store Review | Approved by HOD and forwarded to Store. |
| Partially Issued | Some requested quantities have been issued. |
| Pending Purchase | Purchase is required for unavailable quantities. |
| Completed | All requested items have been issued. |

---

> **Important clarification for development:** If a product is partially available in the Store, the system should ideally issue the available quantity and create a Purchase Request only for the remaining quantity. This will prevent unnecessary purchases and maintain accurate inventory records.
