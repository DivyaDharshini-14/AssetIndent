<?php

namespace Tests\Feature;

use App\Http\Controllers\ApprovalDelegationController;
use App\Http\Controllers\ApprovalTemplateController;
use App\Http\Controllers\Assets\AssetCategoryController;
use App\Http\Controllers\AssetTypes\AssetTypeController;
use App\Http\Controllers\Brands\BrandController;
use App\Http\Controllers\Company\CompanyController;
use App\Http\Controllers\Department\DepartmentController;
use App\Http\Controllers\Designation\DesignationController;
use App\Http\Controllers\Employee\EmployeesController;
use App\Http\Controllers\Employee\EmployeeStaffController;
use App\Http\Controllers\Location\BranchLocationController;
use App\Http\Controllers\RfqController;
use App\Http\Controllers\RoleController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ListingFiltersTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        foreach ([
            'users' => 'emp_code,name,email,mobile_number,designation_id,is_user,employee_status',
            'roles' => 'name,guard_name,description',
            'permissions' => 'name,guard_name',
            'model_has_roles' => 'role_id,model_type,model_id',
            'role_has_permissions' => 'permission_id,role_id',
            'companies' => 'name,city,status',
            'branches' => 'company_id,name,status',
            'branch_locations' => 'branch_id,location_name,status',
            'company_user' => 'company_id,user_id',
            'brands' => 'brand_name,status',
            'designations' => 'designation_name,status',
            'departments' => 'department_name,status,is_default_store',
            'asset_categories' => 'category_name,parent_id,status',
            'asset_types' => 'category_id,sub_category_id,asset_type_name,status',
            'approval_templates' => 'name,module,category_id,is_active',
            'approval_template_steps' => 'approval_template_id,sequence,assignee_type,approver_user_id,is_mandatory',
            'approval_delegations' => 'approver_id,delegate_id,created_by,from_date,to_date,reason,is_active',
            'vendors' => 'name',
            'indents' => 'indent_no',
            'purchase_requisitions' => 'pr_no,indent_id',
            'rfqs' => 'rfq_no,pr_id,status',
            'rfq_vendors' => 'rfq_id,vendor_id,status',
            'vendor_quotations' => 'rfq_id,vendor_id,is_selected',
        ] as $table => $fields) {
            DB::statement("CREATE TABLE $table (id INTEGER PRIMARY KEY, $fields, created_at, updated_at)");
        }

        DB::statement("INSERT INTO users(id,emp_code,name,email,mobile_number,is_user,employee_status) VALUES
            (1,'SA01','Super Admin','admin@example.com','9999999999','yes','active'),
            (2,'EMP01','Alice Buyer','alice@example.com','9876543210','yes','active'),
            (3,'EMP02','Bob Inactive','bob@example.com','9123456789','yes','inactive'),
            (4,'STF01','Charlie Staff','charlie@example.com','9000000001','no','active')");

        DB::statement("INSERT INTO roles(id,name,guard_name,description) VALUES
            (1,'superadmin','web','Full admin'),
            (2,'Indent','web','Indent creator'),
            (3,'Approver','web','Indent approver')");
        DB::statement("INSERT INTO model_has_roles(role_id,model_type,model_id) VALUES
            (1,'App\\Models\\User',1),
            (2,'App\\Models\\User',2),
            (3,'App\\Models\\User',3)");

        DB::statement("INSERT INTO companies(id,name,city,status) VALUES
            (1,'Aaron Tech','Bangalore','active'),
            (2,'Beta Corp','Chennai','inactive')");
        DB::statement("INSERT INTO company_user(company_id,user_id) VALUES(1,2),(2,3),(1,4)");

        DB::statement("INSERT INTO branches(id,company_id,name,status) VALUES
            (1,1,'BLR Main','active'),
            (2,2,'MAA Main','active')");
        DB::statement("INSERT INTO branch_locations(id,branch_id,location_name,status) VALUES
            (1,1,'Main Warehouse','active'),
            (2,2,'Chennai Store','inactive')");

        DB::statement("INSERT INTO brands(id,brand_name,status) VALUES(1,'Dell','active'),(2,'HP','inactive')");
        DB::statement("INSERT INTO designations(id,designation_name,status) VALUES(1,'Manager','active'),(2,'Intern','inactive')");
        DB::statement("INSERT INTO departments(id,department_name,status,is_default_store) VALUES
            (1,'Central Store','active',1),
            (2,'IT Dept','active',0),
            (3,'Old Dept','inactive',0)");

        DB::statement("INSERT INTO asset_categories(id,category_name,parent_id,status) VALUES
            (1,'Computers',null,'active'),
            (2,'Furniture',null,'inactive')");
        DB::statement("INSERT INTO asset_types(id,category_id,asset_type_name,status) VALUES
            (1,1,'Laptop','active'),
            (2,2,'Chair','inactive')");

        DB::statement("INSERT INTO approval_templates(id,name,module,category_id,is_active) VALUES
            (1,'IT Indent Flow',null,1,1),
            (2,'PO Flow','po',2,0)");
        DB::statement("INSERT INTO approval_delegations(id,approver_id,delegate_id,created_by,from_date,to_date,reason,is_active) VALUES
            (1,2,1,1,'2026-12-20','2026-12-25','Annual leave',1),
            (2,3,2,1,'2026-11-01','2026-11-05','Travel',0)");

        DB::statement("INSERT INTO vendors(id,name) VALUES(1,'Acme Supplies'),(2,'Zenith Corp')");
        DB::statement("INSERT INTO purchase_requisitions(id,pr_no) VALUES(1,'PR-0001'),(2,'PR-0002')");
        DB::statement("INSERT INTO rfqs(id,rfq_no,pr_id,status,created_at) VALUES
            (1,'RFQ-0001',1,'Open','2026-12-20 10:00:00'),
            (2,'RFQ-0002',2,'Closed','2026-12-10 10:00:00')");
        DB::statement("INSERT INTO rfq_vendors(id,rfq_id,vendor_id,status) VALUES(1,1,1,'Invited'),(2,2,2,'Invited')");

        $this->admin = User::findOrFail(1);
        $this->actingAs($this->admin);
    }

    public function test_master_listing_filters(): void
    {
        $companies = app(CompanyController::class)->index(Request::create('/companies', 'GET', ['name' => 'Aaron', 'status' => 'active']))->getData()['companies'];
        $this->assertSame(['Aaron Tech'], $companies->pluck('name')->all());

        $brands = app(BrandController::class)->index(Request::create('/brands', 'GET', ['search' => 'HP', 'status' => 'inactive']))->getData()['brands'];
        $this->assertSame(['HP'], $brands->pluck('brand_name')->all());

        $designations = app(DesignationController::class)->index(Request::create('/designation', 'GET', ['search' => 'Man', 'status' => 'active']))->getData()['designations'];
        $this->assertSame(['Manager'], $designations->pluck('designation_name')->all());

        $departments = app(DepartmentController::class)->index(Request::create('/department', 'GET', ['is_default_store' => '1', 'status' => 'active']))->getData()['departments'];
        $this->assertSame(['Central Store'], $departments->pluck('department_name')->all());

        $locations = app(BranchLocationController::class)->index(Request::create('/location', 'GET', ['company_id' => 1, 'status' => 'active']))->getData()['locations'];
        $this->assertSame(['Main Warehouse'], $locations->pluck('location_name')->all());
    }

    public function test_asset_master_and_rfq_filters(): void
    {
        $cats = app(AssetCategoryController::class)->index(Request::create('/asset-category', 'GET', ['search' => 'Comp', 'status' => 'active']))->getData()['categories'];
        $this->assertSame(['Computers'], $cats->pluck('category_name')->all());

        $types = app(AssetTypeController::class)->index(Request::create('/asset-types', 'GET', ['category_id' => 1, 'status' => 'active']))->getData()['assetTypes'];
        $this->assertSame(['Laptop'], $types->pluck('asset_type_name')->all());

        $rfqs = app(RfqController::class)->index(Request::create('/rfqs', 'GET', ['search' => 'Acme', 'status' => 'Open', 'from_date' => '2026-12-15']))->getData()['rfqs'];
        $this->assertSame(['RFQ-0001'], $rfqs->pluck('rfq_no')->all());

        $this->expectException(ValidationException::class);
        app(RfqController::class)->index(Request::create('/rfqs', 'GET', ['from_date' => '2026-12-20', 'to_date' => '2026-12-10']));
    }

    public function test_user_role_staff_and_settings_filters(): void
    {
        $users = app(EmployeesController::class)->index(Request::create('/employees', 'GET', ['search' => 'Alice', 'role_id' => 2, 'employee_status' => 'active']))->getData()['employees'];
        $this->assertSame(['Alice Buyer'], $users->pluck('name')->all());

        $staff = app(EmployeeStaffController::class)->index(Request::create('/employee-staff', 'GET', ['search' => 'Charlie', 'company_id' => 1]))->getData()['employees'];
        $this->assertSame(['Charlie Staff'], $staff->pluck('name')->all());

        $roles = app(RoleController::class)->index(Request::create('/roles', 'GET', ['q' => 'Approver']))->getData()['roles'];
        $this->assertSame(['Approver'], $roles->pluck('name')->all());

        $templates = app(ApprovalTemplateController::class)->index(Request::create('/approval-templates', 'GET', ['module' => 'po', 'is_active' => '0']))->getData()['templates'];
        $this->assertSame(['PO Flow'], $templates->pluck('name')->all());

        $delegations = app(ApprovalDelegationController::class)->index(Request::create('/approval-delegations', 'GET', ['search' => 'Annual', 'is_active' => '1']))->getData()['delegations'];
        $this->assertCount(1, $delegations);
        $this->assertSame('Annual leave', $delegations->first()->reason);
    }
}
