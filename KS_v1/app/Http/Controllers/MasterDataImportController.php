<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Services\MasterDataImportService;
use ZipArchive;

class MasterDataImportController extends Controller
{
    protected MasterDataImportService $importService;

    public function __construct(MasterDataImportService $importService)
    {
        $this->importService = $importService;
    }

    public function index()
    {
        $modules = [
            'companies'        => '01. Companies',
            'branches'         => '02. Branches',
            'branch_locations' => '03. Branch Locations',
            'departments'      => '04. Departments',
            'designations'     => '05. Designations',
            'brands'           => '06. Brands',
            'asset_categories' => '07. Asset Categories',
            'asset_types'      => '08. Asset Types',
            'item_masters'     => '09. Item Masters',
            'vendors'          => '10. Vendors',
        ];

        return view('master-import.index', compact('modules'));
    }

    public function import(Request $request)
    {
        $request->validate([
            'import_type' => 'required|in:single,zip',
            'file'        => 'required|file',
            'module'      => 'required_if:import_type,single',
        ]);

        $uploadedFile = $request->file('file');

        if ($request->import_type === 'zip') {
            return $this->handleZipImport($uploadedFile);
        }

        return $this->handleSingleImport($request->module, $uploadedFile);
    }

    protected function handleSingleImport(string $module, $uploadedFile)
    {
        $ext = strtolower($uploadedFile->getClientOriginalExtension());
        if ($ext !== 'csv' && $ext !== 'txt') {
            return redirect()->back()->with('error', 'Please upload a valid CSV file.');
        }

        $methodMap = [
            'companies'        => 'importCompanies',
            'branches'         => 'importBranches',
            'branch_locations' => 'importBranchLocations',
            'departments'      => 'importDepartments',
            'designations'     => 'importDesignations',
            'brands'           => 'importBrands',
            'asset_categories' => 'importCategories',
            'asset_types'      => 'importAssetTypes',
            'item_masters'     => 'importItemMasters',
            'vendors'          => 'importVendors',
        ];

        if (!isset($methodMap[$module])) {
            return redirect()->back()->with('error', 'Invalid module selected.');
        }

        $method = $methodMap[$module];
        $result = $this->importService->$method($uploadedFile->getRealPath());

        if (!$result['success']) {
            return redirect()->back()->with('error', 'Import Failed: ' . $result['error']);
        }

        $msg = "Import Successful! Created: {$result['created']}, Updated: {$result['updated']}.";
        return redirect()->back()->with('success', $msg)->with('import_details', $result['details'] ?? []);
    }

    protected function handleZipImport($uploadedFile)
    {
        $ext = strtolower($uploadedFile->getClientOriginalExtension());
        if ($ext !== 'zip') {
            return redirect()->back()->with('error', 'Please upload a valid ZIP archive.');
        }

        $zip = new ZipArchive;
        $tempPath = storage_path('app/temp_zip_' . uniqid());

        if ($zip->open($uploadedFile->getRealPath()) === true) {
            $zip->extractTo($tempPath);
            $zip->close();
        } else {
            return redirect()->back()->with('error', 'Failed to extract ZIP file.');
        }

        $order = [
            'companies'        => '01_companies',
            'branches'         => '02_branches',
            'branch_locations' => '03_branch_locations',
            'departments'      => '04_departments',
            'designations'     => '05_designations',
            'brands'           => '06_brands',
            'asset_categories' => '07_asset_categories',
            'asset_types'      => '08_asset_types',
            'item_masters'     => '09_item_masters',
            'vendors'          => '10_vendors',
        ];

        $summary = [];
        $files = glob("{$tempPath}/*.csv");

        foreach ($order as $module => $prefix) {
            $matchingFile = null;
            foreach ($files as $f) {
                if (stripos(basename($f), $prefix) !== false || stripos(basename($f), $module) !== false) {
                    $matchingFile = $f;
                    break;
                }
            }

            if ($matchingFile) {
                $methodMap = [
                    'companies'        => 'importCompanies',
                    'branches'         => 'importBranches',
                    'branch_locations' => 'importBranchLocations',
                    'departments'      => 'importDepartments',
                    'designations'     => 'importDesignations',
                    'brands'           => 'importBrands',
                    'asset_categories' => 'importCategories',
                    'asset_types'      => 'importAssetTypes',
                    'item_masters'     => 'importItemMasters',
                    'vendors'          => 'importVendors',
                ];

                $method = $methodMap[$module];
                $res = $this->importService->$method($matchingFile);

                if (!$res['success']) {
                    // Clean up temp
                    $this->deleteDir($tempPath);
                    return redirect()->back()->with('error', "Import aborted at {$module}: " . $res['error']);
                }

                $summary[] = ucfirst(str_replace('_', ' ', $module)) . " (Created: {$res['created']}, Updated: {$res['updated']})";
            }
        }

        $this->deleteDir($tempPath);

        return redirect()->back()->with('success', 'Full Master Data ZIP imported successfully!')
                                 ->with('zip_summary', $summary);
    }

    protected function deleteDir(string $dir)
    {
        if (is_dir($dir)) {
            $objects = scandir($dir);
            foreach ($objects as $object) {
                if ($object != "." && $object != "..") {
                    if (is_dir($dir . "/" . $object)) {
                        $this->deleteDir($dir . "/" . $object);
                    } else {
                        unlink($dir . "/" . $object);
                    }
                }
            }
            rmdir($dir);
        }
    }
}
