# Purchase Order Approval Process - Implementation Guide

## Overview
A complete Purchase Order (PO) Approval Workflow system has been implemented for your Marfani ERP system. This allows for multi-level approval of purchase orders based on their amount.

## Key Features

### 1. **Tiered Approval System**
The approval workflow is configured based on PO amount:
- **0 - 50,000**: Requires 1 approval from Staff role (Role ID: 3)
- **50,000 - 200,000**: Requires 2 approvals from Manager role (Role ID: 2)
- **200,000+**: Requires 1 approval from Admin role (Role ID: 1)

### 2. **PO Workflow Statuses**
- **Draft**: Initial status when PO is created (no approval needed)
- **Pending Approval**: PO submitted for approval, awaiting reviewer action
- **Approved**: All required approvals completed successfully
- **Rejected**: Rejected by an approver during the workflow

### 3. **Database Tables**

#### New Tables Created:
1. **po_approval_settings**
   - Defines approval requirements by amount
   - Configures which role approves and how many approvals needed
   
2. **po_approval_workflow**
   - Tracks each approval stage
   - Records approver, status, comments, and timestamp
   
3. **po_approval_history**
   - Complete audit trail of all actions
   - Records who did what and when

#### Updated Tables:
- **purchase_orders**
  - Added: `approval_status` (draft, pending_approval, approved, rejected)
  - Added: `approved_by` (user ID of final approver)
  - Added: `approved_date` (timestamp of final approval)

## How to Use

### Creating and Submitting a PO for Approval

1. **Create a Draft PO** (purchase_orders.php)
   - Fill in supplier, PO details, and line items
   - Click "Add Purchase Order" to save as Draft
   - PO stays in "Draft" status with no approval needed yet

2. **Submit for Approval**
   - Open the Draft PO
   - System automatically calculates required approvals based on total amount
   - Click "Submit for Approval" button
   - PO moves to "Pending Approval" status
   - Approval workflow records are created automatically

3. **Approval Workflow Creation**
   - System creates approval records for each required stage
   - Each record is assigned to the appropriate role (not specific user)
   - Users with that role can see pending approvals

### Reviewing and Approving POs

1. **Access PO Approvals Dashboard** (po_approvals.php)
   - Menu: Procurement > PO Approvals
   - Shows all pending approvals for your role
   - Displays: PO Number, Supplier, Amount, Approval Stage, and PO Date

2. **Review a PO**
   - Click "Review & Approve" on any pending PO
   - View full PO details, line items, and approval history
   - See current approval stage
   - Read previous comments from other approvers

3. **Approve or Reject**
   - If PO is pending your approval, an "Approval Action" form appears
   - Choose "Approve" or "Reject"
   - Add comments (optional)
   - Click "Submit Approval"

4. **Workflow Progression**
   - If approved: Moves to next approval stage (if required) or "Approved" status
   - If rejected: PO moves to "Rejected" status (can be resubmitted after revision)
   - All actions are recorded in approval history

### Viewing Approval Status

- **Purchase Orders List** (purchase_orders.php)
  - Shows both PO Status and Approval Status for each order
  - Quick view of where each PO is in the workflow

- **Approval History Tab** (po_approvals.php dashboard)
  - View recently approved and rejected POs
  - See audit trail with dates and comments

## Configuration

### Modifying Approval Settings

The default approval settings are in the `po_approval_settings` table:

```sql
-- View current settings
SELECT * FROM po_approval_settings;

-- To change approval requirements for 50k-200k range:
UPDATE po_approval_settings 
SET required_approvals = 3 
WHERE min_amount = 50000 AND max_amount = 200000;
```

### Default Approval Configuration (as implemented):
| Amount Range | Required Approver Role | Number of Approvals |
|---|---|---|
| $0 - $50,000 | Staff | 1 |
| $50,000 - $200,000 | Manager | 2 |
| $200,000+ | Admin | 1 |

## User Roles and Permissions

- **Admin**: Can create, edit, approve all POs. Can modify approval settings.
- **Manager**: Can create POs, view approvals, and approve for Manager-level amounts.
- **Staff**: Can create POs, view approvals, and approve for Staff-level amounts.
- **Other Roles**: View only (can view POs but cannot approve)

## Workflow Examples

### Example 1: Small PO ($30,000)
1. Supplier creates PO for $30,000
2. Submits for approval
3. One approval from Staff role is required
4. Staff approver reviews and approves
5. PO becomes "Approved" and can proceed

### Example 2: Medium PO ($120,000)
1. Supplier creates PO for $120,000
2. Submits for approval
3. Two approvals from Manager role are required
4. First Manager reviews and approves (moves to Stage 2)
5. Second Manager reviews and approves
6. PO becomes "Approved"

### Example 3: Large PO ($250,000)
1. Supplier creates PO for $250,000
2. Submits for approval
3. One approval from Admin role is required
4. Admin reviews and approves
5. PO becomes "Approved"

## Important Features

### 1. **Approval History Tracking**
Every action is logged:
- Who submitted for approval and when
- Each approval stage with approver name and timestamp
- Comments from each approver
- Rejection reasons if applicable

### 2. **Role-Based Assignment**
- Approvals are assigned to roles, not specific individuals
- Any user with that role can approve
- Flexible team structure

### 3. **Parallel Processing**
- Multiple POs can be in approval workflow simultaneously
- Each PO tracked independently
- No blocking of other workflow stages

### 4. **Audit Trail**
- Complete history in `po_approval_history` table
- Track all changes and actions
- Compliance and reporting ready

## Files Modified/Created

### Modified:
1. **config.php**
   - Added `initializePOApprovalSchema()` function
   - Automatically creates approval tables on first load

2. **purchase_orders.php**
   - Added approval workflow display
   - Submit for approval button
   - Approval action form for reviewers
   - Approval history display
   - Updated PO list to show approval status

3. **marfani_erp_php.sql**
   - Added po_approval_settings table
   - Added po_approval_workflow table
   - Added po_approval_history table
   - Added default approval settings

4. **module_nav.php**
   - Added link to PO Approvals dashboard

### Created:
1. **po_approvals.php**
   - Dashboard for approval management
   - Shows pending approvals for current user's role
   - Recent approved/rejected POs
   - Quick navigation to review POs

## API-like Functions (in purchase_orders.php)

### Approval Submission
```php
// Automatically triggered when "Submit for Approval" is clicked
// Creates approval workflow records based on PO amount
```

### Approval Action
```php
// Triggered when approver approves/rejects
// Updates workflow status and moves to next stage if needed
```

## Troubleshooting

### Q: Why isn't my PO showing in pending approvals?
A: 
- Check if you have the required role for that amount tier
- Verify the PO approval_status is "pending_approval"
- Check po_approval_workflow table for pending records assigned to your role

### Q: Can I edit a PO while it's pending approval?
A: 
- Current implementation allows editing even during approval
- Consider adding edit restrictions during pending approval (future enhancement)
- All history is tracked regardless

### Q: What if I need to change approval settings?
A:
- Update the po_approval_settings table
- New rules apply to future POs only
- Existing workflows continue with original rules

### Q: Can I add more approval stages?
A:
- Modify required_approvals in po_approval_settings
- Example: Change from 1 to 3 approvals for certain amount ranges
- System handles any number of approval stages

## Security Considerations

1. **Role-Based Access**: Only users with the required role can approve
2. **Audit Trail**: Complete history maintained for compliance
3. **Immutable History**: Approval history cannot be altered once recorded
4. **Session Management**: Uses existing login system

## Future Enhancements

Potential improvements you might consider:
1. Auto-email notifications when PO needs approval
2. Approval deadline/timeout mechanism
3. Escalation to higher role if not approved in X days
4. Delegation of approval authority
5. Bulk approval/rejection actions
6. Export approval reports
7. Mobile-friendly approval interface
8. Approval templates/checklists

## Support & Questions

For any issues or customizations needed:
- Review the PO workflow implementation in purchase_orders.php
- Check the approval tables structure in your database
- Enable debug mode to trace workflow creation
- Review approval history for any PO to understand its journey

---

**Implementation Date**: August 18, 2026
**Version**: 1.0
**Status**: Production Ready
