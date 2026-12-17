<?php

namespace App\Http\Controllers\Assets;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Asset;
use App\Models\Branch;
use App\Models\User;
use App\Models\BranchLocation;
use App\Http\Requests\Assets\AssignAssetRequest;
use App\Models\AssetAssignment;
use App\Models\Company;
use App\Models\Department;
use Illuminate\Validation\Rule;

class AssetAssignmentController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    public function getTargets($type){

    if ($type === 'branch') {
        return Branch::visibleToUser(auth()->user())->select('id', 'name')->get();
    }

    if ($type === 'user') {
        return User::select('id', 'name')->get();
    }

    return response()->json([], 400);

    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
       if(!isset($request->asset_id)){
           
           return redirect()->back()->with('error', 'Asset not found');
       }

       $asset = Asset::find($request->asset_id);

       if($asset->status->value != 'available'){

            return redirect()->back()->with('error', 'Asset not available');

       }

       $tab='assignments';

       $companies=Company::active()->select('id','name')->get();
       $departments = Department::active()->orderBy('department_name')->get(['id', 'department_name']);

       $scrollToTabSection = 'assignments';

       return view('assets.assignments.create',compact('asset','tab','companies','departments','scrollToTabSection'));


    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(AssignAssetRequest $request)
    {
        $asset = Asset::find($request->asset_id);

        if(!$asset || $asset->status->value != 'available'){
            return redirect()->back()->with('error', 'Asset not found');
        }        

        $checkInTransit=AssetAssignment::where('asset_id',$asset->id)->where('transfer_status','in_transit')->first();

        if($checkInTransit){
            return redirect()->back()->with('error', 'Asset already in transit');
        }


        // if($request->to_company_id == $asset->company_id && $request->to_branch == $asset->branch_id){

        //      return redirect()->back()->with('error','Cannot Assign Same Branch and Company');
        // }



        $data = $request->validated();

        $data['from_company_id'] = $asset->company_id;
        $data['from_branch'] = $asset->branch_id;
        $data['from_location']  = $asset->location_id;
        $data['assigned_by'] = auth()->user()->id;
        $data['assigned_at'] = now();
        $data['assigned_notes']=$request->notes;

        if (($data['assigned_to'] ?? null) === 'department') {
            $data['transfer_status'] = AssetAssignment::ACCEPTED;
            $data['status'] = 'assigned';
            $data['accepted_by'] = auth()->user()->id;
            $data['accepted_at'] = now();
            $data['assiged_emoloyee'] = null;
        } else {
            $data['transfer_status'] = 'in_transit';
            $data['status'] = 'transferred';
            $data['to_department_id'] = null;
        }
 
        $assignment = $asset->assignments()->create($data);
        $assignment->syncAssetLocationFromTransfer();

        return redirect_to_asset_show_section($asset->fresh(['branch', 'location', 'company']), 'assignments')
            ->with('success', 'Asset assigned successfully.');

    }    

    public function acceptassignment(AssetAssignment $assignment){


        if($assignment->transfer_status != 'in_transit'){

            return redirect()->back()->with('error', 'Assignment cannot be accepted');
        }

          $tab='assignments';

       $asset = Asset::find($assignment->asset_id);

       $locations=BranchLocation::Where('branch_id', $assignment->to_branch)->where('status', 'active')->select('id','location_name')->get();

       $employees = User::query()
           ->activeAssigneesForBranch((int) $assignment->to_branch)
           ->get();


       $scrollToTabSection = 'assignments';

       return view('assets.assignments.accept',compact('asset','tab','assignment','locations','employees','scrollToTabSection'));

    }

    public function acceptassetassignment(Request $request,AssetAssignment $assignment){

        $request->validate([
            'to_location' => 'required',
        ]);

        $assignment->to_location = $request->to_location;

        $assignment->accepted_at = now();

        $assignment->accepted_by = auth()->user()->id;

        $assignment->accepted_notes = $request->accepted_notes;

        $assignment->transfer_status = 'accepted';

        $assignment->status = 'assigned';

        $assignment->save();

        // Ensure company/branch/location are written even if observers miss a edge case.
        $assignment->syncAssetLocationFromTransfer();

        return redirect_to_asset_show_section($assignment->asset_id, 'assignments')
            ->with('success', 'Asset accepted successfully.'); 
    }

    public function rejectassignment(AssetAssignment $assignment){

        if($assignment->transfer_status != 'in_transit'){

            return redirect()->back()->with('error', 'Assignment cannot be rejected');
        }

        $tab='assignments';

        $asset = Asset::find($assignment->asset_id);      

        $scrollToTabSection = 'assignments';

        return view('assets.assignments.reject',compact('assignment','tab','asset','scrollToTabSection'));
    }

    public function rejectassetassignment(Request $request,AssetAssignment $assignment){   
        
         if($assignment->transfer_status != 'in_transit'){

            return redirect()->back()->with('error', 'Assignment cannot be rejected');
        }

        $assignment->rejected_at = now();

        $assignment->rejected_by = auth()->user()->id;

        $assignment->rejected_notes = $request->rejected_notes;

        $assignment->transfer_status = 'rejected';  

        $assignment->status = 'transferred';

        $assignment->save();



        return redirect_to_asset_show_section($assignment->asset_id, 'assignments')
            ->with('success', 'Asset rejected successfully.'); 
    }

    public function returnassignment(AssetAssignment $assignment){

        if($assignment->transfer_status != 'accepted'){

            return redirect()->back()->with('error', 'Assignment cannot be returned');
        }

        $tab='assignments';

       $asset = Asset::find($assignment->asset_id);

       $scrollToTabSection = 'assignments';

       return view('assets.assignments.return',compact('asset','tab','assignment','scrollToTabSection'));
        
    }

    public function returnassetassignment(Request $request,AssetAssignment $assignment){

        $request->validate([
            'return_notes' => 'required',
        ]);


        if($assignment->transfer_status != 'accepted'){

            return redirect()->back()->with('error', 'Assignment cannot be returned');
        }

        $assignment->returned_at = now();

        $assignment->returned_by = auth()->user()->id;

        $assignment->return_notes = $request->return_notes;

        $assignment->transfer_status = 'return';  

        $assignment->status = 'transferred';

        $assignment->save();


        return redirect_to_asset_show_section($assignment->asset_id, 'assignments')
            ->with('success', 'Asset returned successfully.');


    }


    public function acceptReturn(AssetAssignment $assignment){


       if($assignment->transfer_status != 'rejected' && $assignment->transfer_status != 'return'){

            return redirect()->back()->with('error', 'Assignment cannot be accepted');
        }

          $tab='assignments';

       $asset = Asset::find($assignment->asset_id);

       $scrollToTabSection = 'assignments';

       return view('assets.assignments.accept-return',compact('asset','tab','assignment','scrollToTabSection'));


    }

    public function acceptReturnUpdate(Request $request,AssetAssignment $assignment){

        if($assignment->transfer_status != 'rejected' && $assignment->transfer_status != 'return'){

            return redirect()->back()->with('error', 'Assignment cannot be accepted');
        }

        $assignment->transfer_status = 'return_accepted';

        $assignment->status = 'returned';

        $assignment->return_accepted_by=auth()->user()->id;

        $assignment->return_accepted_at=now();

        $assignment->return_accepted_notes=$request->return_accepted_notes;

        $assignment->save();

        return redirect_to_asset_show_section($assignment->asset_id, 'assignments')
            ->with('success', 'Asset - Return accepted successfully.');


    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(AssetAssignment $assignment)
    {
       $tab='assignments';

       $asset = Asset::find($assignment->asset_id);

       if($assignment->transfer_status != 'in_transit'){

        return redirect()->back()->with('error', 'Assignment cannot be edited');

       }

       $companies=Company::active()->select('id','name')->get();

       $branches=Branch::Where('company_id',$assignment->to_company_id)->select('id','name')->get();

       $locations=BranchLocation::Where('branch_id', $assignment->to_branch)->where('status', 'active')->select('id','location_name')->get();

      // print_r($branches); exit;


       $scrollToTabSection = 'assignments';

       return view('assets.assignments.edit',compact('asset','tab','assignment','branches','locations','companies','scrollToTabSection'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(AssignAssetRequest $request, AssetAssignment $assignment)
    {

        if($assignment->transfer_status != 'in_transit'){

            return redirect()->back()->with('error', 'Assignment cannot be updated');
        }

        // if($request->to_company_id == $assignment->company_id && $request->to_branch == $assignment->branch_id){

        //     return redirect()->back()->with('error', 'Cannot Assign Same Branch and Company');
        // }

        $assignment->update($request->validated());

        return redirect_to_asset_show_section($assignment->asset_id, 'assignments')
            ->with('success', 'Assignment updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(AssetAssignment $assignment)
    {
        $asset_id=$assignment->asset_id;

        $assignment->delete();

        return redirect_to_asset_show_section($asset_id, 'assignments')
            ->with('success', 'Assignment deleted successfully.');
    }


    public function assignBulk(){

    $assets = Asset::where('status', 'available')
    ->doesntHave('assignments')
    ->get();

     $companies=Company::active()->select('id','name')->get();
     $departments = Department::active()->orderBy('department_name')->get(['id', 'department_name']);


    return view('assets.assignments.bulk-assign',compact('assets','companies','departments'));
    }

    public function assignBulkProcess(Request $request){

        $request->validate([
            'assets' => 'required|array|min:1',
            'assigned_to' => ['nullable', Rule::in(['branch', 'department'])],
            'to_company_id' => 'required|exists:companies,id',
            'to_branch' => 'required|exists:branches,id',
            'to_department_id' => ['nullable', 'required_if:assigned_to,department', 'exists:departments,id'],
        ], [
            'to_department_id.required_if' => 'Department is required when assigning to department.',
        ]);

        $assignedTo = $request->input('assigned_to', 'branch');


        foreach($request->assets as $asset_id){

            $asset = Asset::find($asset_id);

            if(! $asset || $asset->status->value != 'available'){
                continue;
            }

            $checkInTransit=AssetAssignment::where('asset_id',$asset->id)->where('transfer_status','in_transit')->first(); 
            
            if($checkInTransit){

                continue;
            }

            $data = [];
            $data['assign_date'] = now(); 
            $data['asset_id'] = $asset->id; 
            $data['from_company_id'] = $asset->company_id; 
            $data['from_branch'] = $asset->branch_id; 
            $data['from_location'] = $asset->location_id; 
            $data['assigned_to'] = $assignedTo;
            $data['assigned_by'] = auth()->user()->id; 
            $data['assigned_at'] = now();  
            $data['to_company_id'] = $request->to_company_id; 
            $data['to_branch'] = $request->to_branch;
            $data['to_location'] = $request->to_location;

            if ($assignedTo === 'department') {
                $data['to_department_id'] = $request->to_department_id;
                $data['transfer_status'] = AssetAssignment::ACCEPTED;
                $data['status'] = 'assigned';
                $data['accepted_by'] = auth()->user()->id;
                $data['accepted_at'] = now();
            } else {
                $data['transfer_status'] = 'in_transit';
                $data['status'] = 'transferred';
            }

            $assignment = $asset->assignments()->create($data); 

            if($assignment->transfer_status == 'in_transit'){ 
                $asset->status = 'transferred'; 
                $asset->save(); 
            } elseif ($assignment->transfer_status == AssetAssignment::ACCEPTED) {
                $assignment->syncAssetLocationFromTransfer();
            }



        }


        return redirect()
        ->route('asset.index')
        ->with('success', 'Assets assigned successfully.');
       
        
    }


}
