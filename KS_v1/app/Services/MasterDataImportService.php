<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Models\Company;
use App\Models\Branch;
use App\Models\BranchLocation;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Brand;
use App\Models\AssetCategory;
use App\Models\AssetType;
use App\Models\ItemMaster;
use App\Models\Vendor;
use App\Services\Procurement\DocumentNumberGenerator;

class MasterDataImportService
{
    protected DocumentNumberGenerator $docNumGen;

    public function __construct(DocumentNumberGenerator $docNumGen)
    {
        $this->docNumGen = $docNumGen;
    }

    /**
     * Parse CSV file into rows with normalized column headers
     */
    public function parseCsv(string $filePath): array
    {
        $rows = [];
        if (!file_exists($filePath) || !($handle = fopen($filePath, 'r'))) {
            return $rows;
        }

        $bom = fread($handle, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $header = fgetcsv($handle);
        if (!$header) {
            fclose($handle);
            return $rows;
        }

        $cleanHeader = array_map(function ($h) {
            $h = trim($h);
            $h = preg_replace('/[\x00-\x1F\x7F\xEF\xBB\xBF]/', '', $h);
            return strtolower($h);
        }, $header);

        $lineNum = 1;
        while (($data = fgetcsv($handle)) !== false) {
            $lineNum++;
            if (count(array_filter($data, 'strlen')) === 0) {
                continue;
            }

            $row = [];
            foreach ($cleanHeader as $index => $colName) {
                $val = isset($data[$index]) ? trim($data[$index]) : null;
                $row[$colName] = ($val === '' ? null : $val);
            }
            $row['_line'] = $lineNum;
            $rows[] = $row;
        }

        fclose($handle);
        return $rows;
    }

    /**
     * Import Companies
     */
    public function importCompanies(string $filePath): array
    {
        $rows = $this->parseCsv($filePath);
        $created = 0; $updated = 0; $details = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $r) {
                $name = $r['company_name'] ?? $r['name'] ?? null;
                $code = $r['code'] ?? $r['company_code'] ?? null;

                if (!$name || !$code) {
                    throw new \Exception("Row {$r['_line']}: Both company name and code are required.");
                }

                $data = [
                    'name'           => $name,
                    'code'           => $code,
                    'contact_person' => $r['contact_person'] ?? null,
                    'contact_number' => $r['contact_number'] ?? null,
                    'email'          => $r['email'] ?? null,
                    'address_line_1' => $r['address_line_1'] ?? null,
                    'address_line_2' => $r['address_line_2'] ?? null,
                    'city'           => $r['city'] ?? null,
                    'state'          => $r['state'] ?? null,
                    'country'        => $r['country'] ?? 'India',
                    'pincode'        => $r['pincode'] ?? null,
                    'status'         => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                ];

                $company = Company::where('code', $code)->first();
                if ($company) {
                    $company->update($data);
                    $updated++;
                    $details[] = "Updated: {$name} ({$code})";
                } else {
                    Company::create($data);
                    $created++;
                    $details[] = "Created: {$name} ({$code})";
                }
            }
            DB::commit();
            return ['success' => true, 'created' => $created, 'updated' => $updated, 'details' => $details];
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Import Branches
     */
    public function importBranches(string $filePath): array
    {
        $rows = $this->parseCsv($filePath);
        $created = 0; $updated = 0; $details = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $r) {
                $name = $r['branch_name'] ?? $r['name'] ?? null;
                $code = $r['code'] ?? $r['branch_code'] ?? null;
                $companyRef = $r['company_name'] ?? $r['company_code'] ?? $r['company_id'] ?? null;

                if (!$name || !$code || !$companyRef) {
                    throw new \Exception("Row {$r['_line']}: branch_name, code, and company are required.");
                }

                $company = Company::where('code', $companyRef)->orWhere('name', $companyRef)->first();
                if (!$company) {
                    throw new \Exception("Row {$r['_line']}: Company '{$companyRef}' not found.");
                }

                $data = [
                    'name'           => $name,
                    'code'           => $code,
                    'company_id'     => $company->id,
                    'address'        => $r['address'] ?? null,
                    'city'           => $r['city'] ?? null,
                    'state'          => $r['state'] ?? null,
                    'country'        => $r['country'] ?? 'India',
                    'contact_number' => $r['contact_number'] ?? null,
                    'email'          => $r['email'] ?? null,
                    'status'         => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                ];

                $branch = Branch::where('code', $code)->first();
                if ($branch) {
                    $branch->update($data);
                    $updated++;
                    $details[] = "Updated: {$name} ({$code})";
                } else {
                    Branch::create($data);
                    $created++;
                    $details[] = "Created: {$name} ({$code})";
                }
            }
            DB::commit();
            return ['success' => true, 'created' => $created, 'updated' => $updated, 'details' => $details];
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Import Branch Locations
     */
    public function importBranchLocations(string $filePath): array
    {
        $rows = $this->parseCsv($filePath);
        $created = 0; $updated = 0; $details = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $r) {
                $locName = $r['location_name'] ?? $r['name'] ?? null;
                $branchRef = $r['branch_name'] ?? $r['branch_code'] ?? $r['branch_id'] ?? null;

                if (!$locName || !$branchRef) {
                    throw new \Exception("Row {$r['_line']}: location_name and branch are required.");
                }

                $branch = Branch::where('code', $branchRef)->orWhere('name', $branchRef)->first();
                if (!$branch) {
                    throw new \Exception("Row {$r['_line']}: Branch '{$branchRef}' not found.");
                }

                $data = [
                    'location_name' => $locName,
                    'branch_id'     => $branch->id,
                    'status'        => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                ];

                $location = BranchLocation::where('branch_id', $branch->id)->where('location_name', $locName)->first();
                if ($location) {
                    $location->update($data);
                    $updated++;
                    $details[] = "Updated: {$locName} in {$branch->name}";
                } else {
                    BranchLocation::create($data);
                    $created++;
                    $details[] = "Created: {$locName} in {$branch->name}";
                }
            }
            DB::commit();
            return ['success' => true, 'created' => $created, 'updated' => $updated, 'details' => $details];
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Import Departments
     */
    public function importDepartments(string $filePath): array
    {
        $rows = $this->parseCsv($filePath);
        $created = 0; $updated = 0; $details = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $r) {
                $name = $r['department_name'] ?? $r['name'] ?? null;
                if (!$name) throw new \Exception("Row {$r['_line']}: department_name is required.");

                $data = [
                    'department_name' => $name,
                    'status'          => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active'
                ];

                $dept = Department::where('department_name', $name)->first();
                if ($dept) {
                    $dept->update($data);
                    $updated++;
                    $details[] = "Updated: {$name}";
                } else {
                    Department::create($data);
                    $created++;
                    $details[] = "Created: {$name}";
                }
            }
            DB::commit();
            return ['success' => true, 'created' => $created, 'updated' => $updated, 'details' => $details];
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Import Designations
     */
    public function importDesignations(string $filePath): array
    {
        $rows = $this->parseCsv($filePath);
        $created = 0; $updated = 0; $details = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $r) {
                $name = $r['designation_name'] ?? $r['name'] ?? null;
                if (!$name) throw new \Exception("Row {$r['_line']}: designation_name is required.");

                $data = [
                    'designation_name' => $name,
                    'status'           => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active'
                ];

                $desig = Designation::where('designation_name', $name)->first();
                if ($desig) {
                    $desig->update($data);
                    $updated++;
                    $details[] = "Updated: {$name}";
                } else {
                    Designation::create($data);
                    $created++;
                    $details[] = "Created: {$name}";
                }
            }
            DB::commit();
            return ['success' => true, 'created' => $created, 'updated' => $updated, 'details' => $details];
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Import Brands
     */
    public function importBrands(string $filePath): array
    {
        $rows = $this->parseCsv($filePath);
        $created = 0; $updated = 0; $details = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $r) {
                $name = $r['brand_name'] ?? $r['name'] ?? null;
                if (!$name) throw new \Exception("Row {$r['_line']}: brand_name is required.");

                $data = [
                    'brand_name'        => $name,
                    'brand_description' => $r['brand_description'] ?? $r['description'] ?? null,
                    'status'            => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active'
                ];

                $brand = Brand::where('brand_name', $name)->first();
                if ($brand) {
                    $brand->update($data);
                    $updated++;
                    $details[] = "Updated: {$name}";
                } else {
                    Brand::create($data);
                    $created++;
                    $details[] = "Created: {$name}";
                }
            }
            DB::commit();
            return ['success' => true, 'created' => $created, 'updated' => $updated, 'details' => $details];
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Import Asset Categories (Pass 1: Mains, Pass 2: Subs)
     */
    public function importCategories(string $filePath): array
    {
        $rows = $this->parseCsv($filePath);
        $created = 0; $updated = 0; $details = [];

        DB::beginTransaction();
        try {
            // Pass 1: Main categories
            foreach ($rows as $r) {
                $catName = $r['category_name'] ?? $r['name'] ?? null;
                $parentName = trim((string)($r['parent_category'] ?? $r['parent_id'] ?? ''));
                if (!$catName) continue;

                if ($parentName === '') {
                    $cat = AssetCategory::where('category_name', $catName)->whereNull('parent_id')->first();
                    $data = [
                        'category_name' => $catName,
                        'parent_id'     => null,
                        'item_type'     => strtolower($r['item_type'] ?? 'asset') === 'consumable' ? 'consumable' : 'asset',
                        'status'        => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                    ];
                    if ($cat) {
                        $cat->update($data);
                        $updated++;
                        $details[] = "Updated Main: {$catName}";
                    } else {
                        AssetCategory::create($data);
                        $created++;
                        $details[] = "Created Main: {$catName}";
                    }
                }
            }

            // Pass 2: Sub-categories
            foreach ($rows as $r) {
                $catName = $r['category_name'] ?? $r['name'] ?? null;
                $parentName = trim((string)($r['parent_category'] ?? $r['parent_id'] ?? ''));
                if (!$catName || $parentName === '') continue;

                $parent = AssetCategory::where('category_name', $parentName)->first();
                if (!$parent) {
                    throw new \Exception("Row {$r['_line']}: Parent category '{$parentName}' not found for '{$catName}'.");
                }

                $cat = AssetCategory::where('category_name', $catName)->where('parent_id', $parent->id)->first();
                $data = [
                    'category_name' => $catName,
                    'parent_id'     => $parent->id,
                    'item_type'     => strtolower($r['item_type'] ?? 'asset') === 'consumable' ? 'consumable' : 'asset',
                    'status'        => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                ];
                if ($cat) {
                    $cat->update($data);
                    $updated++;
                    $details[] = "Updated Sub: {$catName} (Parent: {$parent->category_name})";
                } else {
                    AssetCategory::create($data);
                    $created++;
                    $details[] = "Created Sub: {$catName} (Parent: {$parent->category_name})";
                }
            }

            DB::commit();
            return ['success' => true, 'created' => $created, 'updated' => $updated, 'details' => $details];
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Import Asset Types
     */
    public function importAssetTypes(string $filePath): array
    {
        $rows = $this->parseCsv($filePath);
        $created = 0; $updated = 0; $details = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $r) {
                $typeName = $r['asset_type_name'] ?? $r['name'] ?? null;
                $catRef = $r['category_name'] ?? $r['category_id'] ?? null;
                $subCatRef = $r['sub_category_name'] ?? $r['sub_category_id'] ?? null;

                if (!$typeName || !$catRef) {
                    throw new \Exception("Row {$r['_line']}: asset_type_name and category_name are required.");
                }

                $category = AssetCategory::where('category_name', $catRef)->first();
                if (!$category) throw new \Exception("Row {$r['_line']}: Category '{$catRef}' not found.");

                $subCategory = null;
                if ($subCatRef) {
                    $subCategory = AssetCategory::where('category_name', $subCatRef)->first();
                    if (!$subCategory) throw new \Exception("Row {$r['_line']}: Sub category '{$subCatRef}' not found.");
                }

                $data = [
                    'asset_type_name'        => $typeName,
                    'category_id'            => $category->id,
                    'sub_category_id'        => $subCategory ? $subCategory->id : null,
                    'asset_type_description' => $r['asset_type_description'] ?? $r['description'] ?? null,
                    'status'                 => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                ];

                $assetType = AssetType::where('asset_type_name', $typeName)->first();
                if ($assetType) {
                    $assetType->update($data);
                    $updated++;
                    $details[] = "Updated: {$typeName}";
                } else {
                    AssetType::create($data);
                    $created++;
                    $details[] = "Created: {$typeName}";
                }
            }
            DB::commit();
            return ['success' => true, 'created' => $created, 'updated' => $updated, 'details' => $details];
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Import Item Masters
     */
    public function importItemMasters(string $filePath): array
    {
        $rows = $this->parseCsv($filePath);
        $created = 0; $updated = 0; $details = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $r) {
                $itemName = $r['item_name'] ?? $r['name'] ?? null;
                $catRef = $r['category_name'] ?? $r['category_id'] ?? null;
                $typeRef = $r['asset_type_name'] ?? $r['asset_type_id'] ?? null;

                if (!$itemName || !$catRef || !$typeRef) {
                    throw new \Exception("Row {$r['_line']}: item_name, category_name, and asset_type_name are required.");
                }

                $cat = AssetCategory::where('category_name', $catRef)->first();
                if (!$cat) throw new \Exception("Row {$r['_line']}: Category '{$catRef}' not found.");

                $type = AssetType::where('asset_type_name', $typeRef)->first();
                if (!$type) throw new \Exception("Row {$r['_line']}: Asset Type '{$typeRef}' not found.");

                $itemCode = $r['item_code'] ?? null;
                if (!$itemCode) {
                    $itemCode = $this->docNumGen->next('ITM', ItemMaster::class, 'item_code');
                }

                $data = [
                    'item_name'     => $itemName,
                    'item_code'     => $itemCode,
                    'category_id'   => $cat->id,
                    'asset_type_id' => $type->id,
                    'uom'           => $r['uom'] ?? null,
                    'description'   => $r['description'] ?? null,
                    'status'        => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                ];

                $item = ItemMaster::where('item_code', $itemCode)->first();
                if ($item) {
                    $item->update($data);
                    $updated++;
                    $details[] = "Updated: {$itemName} ({$itemCode})";
                } else {
                    ItemMaster::create($data);
                    $created++;
                    $details[] = "Created: {$itemName} ({$itemCode})";
                }
            }
            DB::commit();
            return ['success' => true, 'created' => $created, 'updated' => $updated, 'details' => $details];
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Import Vendors
     */
    public function importVendors(string $filePath): array
    {
        $rows = $this->parseCsv($filePath);
        $created = 0; $updated = 0; $details = [];

        DB::beginTransaction();
        try {
            foreach ($rows as $r) {
                $name = $r['name'] ?? $r['vendor_name'] ?? null;
                $phone = $r['phone_number'] ?? $r['contact_number'] ?? $r['phone'] ?? null;

                if (!$name || !$phone) {
                    throw new \Exception("Row {$r['_line']}: Vendor name and phone_number are required.");
                }

                $brandIds = [];
                if (!empty($r['brands'])) {
                    $brandNames = array_map('trim', explode(',', $r['brands']));
                    $brandIds = Brand::whereIn('brand_name', $brandNames)->pluck('id')->toArray();
                }

                $data = [
                    'name'         => $name,
                    'phone_number' => $phone,
                    'email'        => $r['email'] ?? null,
                    'gst_number'   => $r['gst_number'] ?? null,
                    'address'      => $r['address'] ?? null,
                    'city'         => $r['city'] ?? null,
                    'state'        => $r['state'] ?? null,
                    'country'      => $r['country'] ?? 'India',
                    'brands'       => $brandIds,
                    'notes'        => $r['notes'] ?? null,
                    'status'       => strtolower($r['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                ];

                $vendor = Vendor::where('phone_number', $phone)->orWhere('name', $name)->first();
                if ($vendor) {
                    $vendor->update($data);
                    $updated++;
                    $details[] = "Updated: {$name} ({$phone})";
                } else {
                    Vendor::create($data);
                    $created++;
                    $details[] = "Created: {$name} ({$phone})";
                }
            }
            DB::commit();
            return ['success' => true, 'created' => $created, 'updated' => $updated, 'details' => $details];
        } catch (\Throwable $e) {
            DB::rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
