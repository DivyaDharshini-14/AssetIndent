<?php

namespace Tests\Feature\Procurement;

use App\Http\Controllers\IndentController;
use App\Models\Indent;
use App\Models\PurchaseRequisition;
use App\Models\User;
use App\Services\Procurement\ApprovalWorkflowService;
use App\Services\Procurement\Exceptions\ProcurementException;
use App\Services\Procurement\IndentCatalog;
use App\Services\Procurement\ProcurementActivityLogger;
use App\Services\Procurement\ProcurementNotificationService;
use App\Services\Procurement\PurchaseRequisitionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class IndentCatalogTest extends TestCase
{
    private IndentController $controller;
    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        $pdo = DB::connection()->getPdo();
        $pdo->sqliteCreateFunction('GET_LOCK', fn () => 1);
        $pdo->sqliteCreateFunction('RELEASE_LOCK', fn () => 1);
        // Minimal isolated fixture for the MySQL-specific procurement schema.
        foreach ([
            'users' => 'name,status,is_user',
            'approval_delegations' => 'delegate_id,approver_id,is_active,from_date,to_date',
            'roles' => 'name,guard_name',
            'model_has_roles' => 'model_id,model_type,role_id',
            'departments' => 'department_name,status,is_default_store',
            'department_user' => 'department_id,user_id',
            'user_allowed_to_stores' => 'department_id,user_id',
            'companies' => 'name',
            'branches' => 'company_id',
            'branch_user' => 'user_id,branch_id',
            'company_user' => 'user_id,company_id',
            'asset_categories' => 'category_name,item_type,parent_id',
            'asset_types' => 'asset_type_name',
            'assets' => 'asset_name,category_id,asset_type_id,company_id,branch_id,department_id,location_id,indent_id,status,updated_by',
            'asset_assignments' => 'asset_id,assign_date,assigned_to,assiged_emoloyee,assigned_by,assigned_at,from_company_id,from_branch,from_location,to_company_id,to_branch,to_location,transfer_status,status,accepted_by,accepted_at,accepted_notes,notes,assigned_notes',
            'item_masters' => 'item_name,item_code,status,category_id,asset_type_id,uom,deleted_at',
            'indents' => 'indent_no,request_date,requested_at,department_id,from_store_id,to_store_id,item_category_id,requested_by,priority,is_urgent,tag,required_date,purpose,remarks,status,deleted_at,current_level,current_sequence,approval_status,assigned_permission,assigned_approver_id,approval_template_id,approved_at,submitted_at,finalized_at',
            'indent_items' => 'indent_id,item_name,category_id,item_type,description,manufacturer,composition,item_remarks,quantity,unit,estimated_price,total_amount,stock_in_hand,facility_stock_in_hand,to_stock_in_hand',
            'approval_templates' => 'module,category_id,is_active,name',
            'approval_template_steps' => 'approval_template_id,sequence,assignee_type,approver_user_id,is_mandatory',
            'indent_approval_steps' => 'indent_id,template_step_id,sequence,assignee_type,approver_user_id,assignee_role,assignee_permission,assignee_label,is_mandatory,status,acted_by,acted_at,remarks,on_behalf_of_id',
            'approval_history' => 'indent_id,workflow_id,sequence,approver_id,action,remarks,action_date,on_behalf_of_id',
            'purchase_requisitions' => 'pr_no,fan_no,indent_id,required_date,purchase_officer_id,created_by,requisition_store_id,status,created_from_approval_at,remarks,closed_by,closed_at,close_reason,processed_at,deleted_at',
        ] as $table => $fields) {
            DB::statement("CREATE TABLE $table (id INTEGER PRIMARY KEY, $fields, created_at, updated_at)");
        }
        DB::statement("INSERT INTO users(id,name,status,is_user) VALUES(1,'Buyer','active','yes'),(2,'Approver','active','yes')");
        DB::statement("INSERT INTO departments(id,department_name,status,is_default_store) VALUES (1,'IT','active',0),(2,'Main','active',1),(3,'Remote','active',0),(4,'Other','active',0)");
        DB::statement('INSERT INTO department_user(department_id,user_id) VALUES(1,1)');
        DB::statement('INSERT INTO user_allowed_to_stores(department_id,user_id) VALUES(3,1)');
        DB::statement('INSERT INTO companies(id) VALUES(1),(2)');
        DB::statement('INSERT INTO branches(id,company_id) VALUES(1,1),(2,1)');
        DB::statement('INSERT INTO company_user(user_id,company_id) VALUES(1,1)');
        DB::statement('INSERT INTO branch_user(user_id,branch_id) VALUES(1,1)');
        DB::statement("INSERT INTO asset_categories(id,category_name) VALUES(1,'IT')");
        DB::statement("INSERT INTO item_masters(id,item_name,item_code,status,category_id,asset_type_id,uom,deleted_at) VALUES
            (1,'Mouse','M1','active',1,1,'Nos',null),(2,'Keyboard','K1','active',1,1,'Nos',null),
            (3,'Old','O','inactive',1,1,'Nos',null),(4,'Deleted','D','active',1,1,'Nos','2025-01-01'),
            (5,'Mouse','M2','active',1,2,'Nos',null)");
        DB::statement("INSERT INTO assets(id,asset_name,category_id,asset_type_id,company_id,branch_id,department_id,status) VALUES
            (1,'Mouse',1,1,1,1,2,'available'),(2,'Mouse',1,1,1,1,2,'assigned'),(3,'Mouse',1,1,2,1,2,'available'),
            (4,'Mouse',1,1,1,2,2,'available'),(5,'Mouse',1,1,1,1,3,'available'),(6,'Mouse',1,1,1,1,3,'available'),
            (7,'Mouse',1,1,1,1,null,'available')");
        DB::statement("INSERT INTO asset_assignments(asset_id,transfer_status) VALUES(7,'in_transit')");
        DB::statement("INSERT INTO indent_items(item_name) VALUES ('Keyboard'),('Pendrive'),('Mouse')");
        (require database_path('migrations/2026_12_21_000001_link_indent_items_to_item_masters.php'))->up();
        $this->actor = User::findOrFail(1);
        $this->actingAs($this->actor);
        $this->mock(ProcurementActivityLogger::class)->shouldIgnoreMissing();
        $this->mock(ProcurementNotificationService::class)->shouldIgnoreMissing();
        $this->controller = app(IndentController::class);
    }

    private function request(array $data): Request
    {
        $request = Request::create('/', 'POST', $data + [
            'priority' => 'Low', 'purpose' => 'Test', 'from_store_id' => 1, 'to_store_id' => 2,
        ]);
        $request->setUserResolver(fn () => $this->actor);

        return $request;
    }

    private function line(?int $id = 1, string $name = 'Mouse', int $qty = 1): array
    {
        return ['item_master_id' => $id, 'item_name' => $name, 'quantity' => $qty, 'unit' => 'forged'];
    }

    public function test_render_forms(): void
    {
        $this->controller->store($this->request(['items' => [$this->line()]]));
        $responses = [];
        foreach ([2, 3] as $store) {
            $responses[$store] = $this->controller->suggestItems($this->request(['to_store_id' => $store]))->getData(true);
        }
        $template = file_get_contents(resource_path('views/indents/create.blade.php'));
        $template = preg_replace('/^@(extends|section|endsection).*$/m', '', $template);
        foreach (['create' => $this->controller->create(), 'edit' => $this->controller->edit(Indent::first())] as $page => $view) {
            $html = \Illuminate\Support\Facades\Blade::render($template, $view->getData() + ['errors' => new \Illuminate\Support\ViewErrorBag()]);
            $this->assertStringContainsString('Asset Name', $html);
            $this->assertStringNotContainsString('Item Code', $html);
            file_put_contents(base_path("indent-$page.html"), '<script>const data='.json_encode($responses).';</script>'.$html.file_get_contents(base_path('indent-ui.txt')));
        }
    }

    public function test_search_and_isolated_stock(): void
    {
        foreach ([2, 3] as $store) {
            $response = $this->controller->suggestItems($this->request(['to_store_id' => $store]));
            $this->assertSame(['K1' => 0, 'M1' => 3, 'M2' => 0], array_column($response->getData(true)['results'], 'stock', 'item_code'));
        }

        // Admin users are also scoped by their assigned company and branch.
        DB::statement("INSERT INTO roles(id,name,guard_name) VALUES(1,'Super Admin','web')");
        DB::statement("INSERT INTO model_has_roles(role_id,model_type,model_id) VALUES(1,'App\\\\Models\\\\User',1)");
        $admin = User::findOrFail(1);
        $this->actingAs($admin);
        $adminResponse = $this->controller->suggestItems(
            $this->request(['to_store_id' => 2])->setUserResolver(fn () => $admin)
        );
        $this->assertSame(['K1' => 0, 'M1' => 3, 'M2' => 0], array_column($adminResponse->getData(true)['results'], 'stock', 'item_code'));

        $this->expectException(ValidationException::class);
        $this->controller->suggestItems($this->request(['to_store_id' => 4]));
    }

    public function test_transfer_from_store_uses_branch_stock_rules(): void
    {
        // Add a directly created asset (department_id = null) in the same company/branch (total available = 4).
        DB::statement("INSERT INTO assets(id,asset_name,category_id,asset_type_id,company_id,branch_id,department_id,status) VALUES(8,'Mouse',1,1,1,1,null,'available')");

        $this->controller->store($this->request(['items' => [$this->line(1, 'Mouse', 4)]]));
        $indent = Indent::firstOrFail();
        DB::statement("INSERT INTO approval_templates(id,is_active,name) VALUES(1,1,'Default')");
        DB::statement("INSERT INTO approval_template_steps(approval_template_id,sequence,assignee_type,approver_user_id,is_mandatory) VALUES(1,1,'user',2,1)");
        $workflow = app(ApprovalWorkflowService::class);
        $pending = $workflow->submit($indent, $this->actor);
        $workflow->approve($pending, User::findOrFail(2));

        $pr = PurchaseRequisition::firstOrFail();
        $prService = app(PurchaseRequisitionService::class);
        $prService->transferFromStore($pr, User::findOrFail(2));

        // All 4 matching assets in company 1 / branch 1 are now assigned; other company, other branch, and in-transit remain untouched.
        $this->assertSame(['assigned', 'assigned', 'available', 'available', 'assigned', 'assigned', 'available', 'assigned'], DB::table('assets')->orderBy('id')->pluck('status')->all());

        // Requesting another Mouse must fail even though other-company, other-branch, and in-transit assets exist.
        $this->controller->store($this->request(['items' => [$this->line(1, 'Mouse', 1)]]));
        $indent2 = Indent::orderByDesc('id')->firstOrFail();
        $pending2 = $workflow->submit($indent2, $this->actor);
        $workflow->approve($pending2, User::findOrFail(2));
        $pr2 = PurchaseRequisition::orderByDesc('id')->firstOrFail();

        $this->expectException(ProcurementException::class);
        $prService->transferFromStore($pr2, User::findOrFail(2));
    }

    public function test_multi_branch_user_stock_and_indent_scope(): void
    {
        // Give user 1 access to branch 2 (company 1) as well. Asset #4 is in company 1, branch 2.
        DB::statement('INSERT INTO branch_user(user_id,branch_id) VALUES(1,2)');

        $response = $this->controller->suggestItems($this->request(['to_store_id' => 2]));
        $this->assertSame(['K1' => 0, 'M1' => 4, 'M2' => 0], array_column($response->getData(true)['results'], 'stock', 'item_code'));

        // Create an indent by user 1, then query stock as user 2 (who belongs to company 2, branch 3).
        $this->controller->store($this->request(['items' => [$this->line(1, 'Mouse', 1)]]));
        $indent = Indent::firstOrFail();

        DB::statement('INSERT INTO branches(id,company_id) VALUES(3,2)');
        DB::statement('INSERT INTO company_user(user_id,company_id) VALUES(2,2)');
        DB::statement('INSERT INTO branch_user(user_id,branch_id) VALUES(2,3)');
        DB::statement('INSERT INTO user_allowed_to_stores(department_id,user_id) VALUES(2,2)');
        $officer = User::findOrFail(2);
        $this->actingAs($officer);

        $editResponse = $this->controller->suggestItems(
            $this->request(['to_store_id' => 2, 'indent_id' => $indent->id])->setUserResolver(fn () => $officer)
        );
        $this->assertSame(['K1' => 0, 'M1' => 4, 'M2' => 0], array_column($editResponse->getData(true)['results'], 'stock', 'item_code'));
        $this->assertSame(['mouse' => 4], app(IndentCatalog::class)->availableCountsForIndent($indent->load(['requestedBy', 'items'])));
    }

    public function test_transfer_from_store_fails_when_indent_missing_company_or_branch(): void
    {
        // Officer (user 2) has company 1 & branch 1, but requester (user 1) has none.
        DB::statement('DELETE FROM company_user WHERE user_id = 1');
        DB::statement('DELETE FROM branch_user WHERE user_id = 1');
        DB::statement('INSERT INTO company_user(user_id,company_id) VALUES(2,1)');
        DB::statement('INSERT INTO branch_user(user_id,branch_id) VALUES(2,1)');

        $this->controller->store($this->request(['items' => [$this->line(1, 'Mouse', 1)]]));
        $indent = Indent::firstOrFail();
        DB::statement("INSERT INTO approval_templates(id,is_active,name) VALUES(1,1,'Default')");
        DB::statement("INSERT INTO approval_template_steps(approval_template_id,sequence,assignee_type,approver_user_id,is_mandatory) VALUES(1,1,'user',2,1)");
        $workflow = app(ApprovalWorkflowService::class);
        $pending = $workflow->submit($indent, $this->actor);
        $workflow->approve($pending, User::findOrFail(2));

        $pr = PurchaseRequisition::firstOrFail();

        $this->expectException(ProcurementException::class);
        $this->expectExceptionMessage('Cannot transfer from store: the indent is missing a company or branch.');
        app(PurchaseRequisitionService::class)->transferFromStore($pr, User::findOrFail(2));
    }

    public function test_transfer_from_store_falls_back_to_from_store_when_department_id_is_null(): void
    {
        $this->controller->store($this->request(['items' => [$this->line(1, 'Mouse', 1)]]));
        $indent = Indent::firstOrFail();

        DB::statement("INSERT INTO approval_templates(id,is_active,name) VALUES(1,1,'Default')");
        DB::statement("INSERT INTO approval_template_steps(approval_template_id,sequence,assignee_type,approver_user_id,is_mandatory) VALUES(1,1,'user',2,1)");
        $workflow = app(ApprovalWorkflowService::class);
        $pending = $workflow->submit($indent, $this->actor);
        $workflow->approve($pending, User::findOrFail(2));

        DB::table('indents')->where('id', $indent->id)->update(['department_id' => null]);

        $pr = PurchaseRequisition::firstOrFail();
        app(PurchaseRequisitionService::class)->transferFromStore($pr, User::findOrFail(2));

        $this->assertSame(1, (int) DB::table('assets')->where('indent_id', $indent->id)->value('department_id'));
    }

    public function test_invalid_lines_and_stores_are_atomic(): void
    {
        foreach ([$this->line(null, 'Pendrive'), $this->line(999), $this->line(3, 'Old'), $this->line(4, 'Deleted'),
            $this->line(1, 'Keyboard'), $this->line(1, 'Mouse', 0)] as $bad) {
            try {
                $this->controller->store($this->request(['items' => [$this->line(), $bad]]));
                $this->fail('Accepted invalid row');
            } catch (ValidationException $e) {
                $this->assertSame(0, Indent::count());
                $this->assertSame(3, DB::table('indent_items')->count());
                if ($bad['quantity']) {
                    $this->assertSame(IndentCatalog::INVALID, $e->validator->errors()->first());
                }
            }
        }
        $this->expectException(ValidationException::class);
        $this->controller->store($this->request(['items' => [$this->line()], 'from_store_id' => 4]));
    }

    public function test_history_and_draft_through_approval(): void
    {
        $this->assertSame([2, null, null], DB::table('indent_items')->orderBy('id')->pluck('item_master_id')->all());
        $before = DB::table('assets')->get();
        $this->controller->store($this->request(['items' => [$this->line(), $this->line(2, 'Keyboard', 7)]]));
        $indent = Indent::firstOrFail();
        $this->assertSame('Nos', $indent->items()->first()->unit);
        $this->controller->update($this->request(['items' => [$this->line(1, 'Mouse', 20)]]), $indent);
        $this->assertSame(20, $indent->items()->first()->quantity);
        $this->assertEquals($before, DB::table('assets')->get());
        DB::table('item_masters')->where('id', 1)->update(['status' => 'inactive']);
        $workflow = app(ApprovalWorkflowService::class);
        try {
            $workflow->submit($indent, $this->actor);
            $this->fail('Inactive line was submitted');
        } catch (ValidationException $e) {
            $this->assertSame(IndentCatalog::INVALID, $e->validator->errors()->first());
        }
        DB::table('item_masters')->where('id', 1)->update(['status' => 'active']);
        DB::statement("INSERT INTO approval_templates(id,is_active,name) VALUES(1,1,'Default')");
        DB::statement("INSERT INTO approval_template_steps(approval_template_id,sequence,assignee_type,approver_user_id,is_mandatory) VALUES(1,1,'user',2,1)");
        $pending = $workflow->submit($indent, $this->actor);
        $workflow->approve($pending, User::findOrFail(2));
        $this->assertDatabaseHas('purchase_requisitions', ['indent_id' => $indent->id]);
        $this->assertEquals($before, DB::table('assets')->get());
    }
}
