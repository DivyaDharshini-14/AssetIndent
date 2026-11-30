<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\MasterDataImportService;

class ImportMasterDataCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'master:import 
                            {--module= : The module to import (companies, branches, locations, departments, designations, brands, categories, types, items, vendors, or all)}
                            {--file= : Specific CSV filename}
                            {--path= : Custom folder path where CSVs are stored}';

    /**
     * The command description.
     *
     * @var string
     */
    protected $description = 'Import master data from CSV files one by one or all at once';

    protected MasterDataImportService $importService;

    public function __construct(MasterDataImportService $importService)
    {
        parent::__construct();
        $this->importService = $importService;
    }

    public function handle()
    {
        $path = $this->option('path') ?: storage_path('app/master_csv');

        if (!is_dir($path)) {
            $this->error("Directory not found: {$path}");
            return Command::FAILURE;
        }

        $module = strtolower((string)$this->option('module'));
        $file = $this->option('file');

        $target = $module ?: ($file ? pathinfo($file, PATHINFO_FILENAME) : 'all');
        $target = strtolower(trim($target));

        $this->info("Import source folder: {$path}");

        $map = [
            'companies'        => ['method' => 'importCompanies',       'file' => '01_companies'],
            '01_companies'     => ['method' => 'importCompanies',       'file' => '01_companies'],
            'company'          => ['method' => 'importCompanies',       'file' => '01_companies'],
            '01'               => ['method' => 'importCompanies',       'file' => '01_companies'],

            'branches'         => ['method' => 'importBranches',        'file' => '02_branches'],
            '02_branches'      => ['method' => 'importBranches',        'file' => '02_branches'],
            'branch'           => ['method' => 'importBranches',        'file' => '02_branches'],
            '02'               => ['method' => 'importBranches',        'file' => '02_branches'],

            'branch_locations' => ['method' => 'importBranchLocations', 'file' => '03_branch_locations'],
            '03_branch_locations' => ['method' => 'importBranchLocations', 'file' => '03_branch_locations'],
            'locations'        => ['method' => 'importBranchLocations', 'file' => '03_branch_locations'],
            'location'         => ['method' => 'importBranchLocations', 'file' => '03_branch_locations'],
            '03'               => ['method' => 'importBranchLocations', 'file' => '03_branch_locations'],

            'departments'      => ['method' => 'importDepartments',     'file' => '04_departments'],
            '04_departments'   => ['method' => 'importDepartments',     'file' => '04_departments'],
            'department'       => ['method' => 'importDepartments',     'file' => '04_departments'],
            '04'               => ['method' => 'importDepartments',     'file' => '04_departments'],

            'designations'     => ['method' => 'importDesignations',    'file' => '05_designations'],
            '05_designations'  => ['method' => 'importDesignations',    'file' => '05_designations'],
            'designation'      => ['method' => 'importDesignations',    'file' => '05_designations'],
            '05'               => ['method' => 'importDesignations',    'file' => '05_designations'],

            'brands'           => ['method' => 'importBrands',          'file' => '06_brands'],
            '06_brands'        => ['method' => 'importBrands',          'file' => '06_brands'],
            'brand'            => ['method' => 'importBrands',          'file' => '06_brands'],
            '06'               => ['method' => 'importBrands',          'file' => '06_brands'],

            'asset_categories' => ['method' => 'importCategories',      'file' => '07_asset_categories'],
            '07_asset_categories' => ['method' => 'importCategories',   'file' => '07_asset_categories'],
            'categories'       => ['method' => 'importCategories',      'file' => '07_asset_categories'],
            'category'         => ['method' => 'importCategories',      'file' => '07_asset_categories'],
            '07'               => ['method' => 'importCategories',      'file' => '07_asset_categories'],

            'asset_types'      => ['method' => 'importAssetTypes',      'file' => '08_asset_types'],
            '08_asset_types'   => ['method' => 'importAssetTypes',      'file' => '08_asset_types'],
            'types'            => ['method' => 'importAssetTypes',      'file' => '08_asset_types'],
            'type'             => ['method' => 'importAssetTypes',      'file' => '08_asset_types'],
            '08'               => ['method' => 'importAssetTypes',      'file' => '08_asset_types'],

            'item_masters'     => ['method' => 'importItemMasters',     'file' => '09_item_masters'],
            '09_item_masters'  => ['method' => 'importItemMasters',     'file' => '09_item_masters'],
            'items'            => ['method' => 'importItemMasters',     'file' => '09_item_masters'],
            'item'             => ['method' => 'importItemMasters',     'file' => '09_item_masters'],
            '09'               => ['method' => 'importItemMasters',     'file' => '09_item_masters'],

            'vendors'          => ['method' => 'importVendors',         'file' => '10_vendors'],
            '10_vendors'       => ['method' => 'importVendors',         'file' => '10_vendors'],
            'vendor'           => ['method' => 'importVendors',         'file' => '10_vendors'],
            '10'               => ['method' => 'importVendors',         'file' => '10_vendors'],
        ];

        if ($target === 'all') {
            return $this->importAll($path);
        }

        if (isset($map[$target])) {
            return $this->runSingleImport($path, $map[$target]['file'], $map[$target]['method']);
        }

        $this->warn("Unknown module: '{$target}'. Valid options: companies, branches, locations, departments, designations, brands, categories, types, items, vendors, all.");
        return Command::FAILURE;
    }

    protected function findCsvFile(string $path, string $keyword): ?string
    {
        $files = glob("{$path}/*.csv");
        foreach ($files as $file) {
            $base = basename($file);
            if (stripos($base, $keyword) !== false) {
                return $file;
            }
        }
        return null;
    }

    protected function runSingleImport(string $path, string $prefix, string $method): int
    {
        $file = $this->findCsvFile($path, $prefix);
        if (!$file) {
            $this->error("File for {$prefix} not found in {$path}");
            return Command::FAILURE;
        }

        $this->info("--- Importing {$prefix} (" . basename($file) . ") ---");
        $res = $this->importService->$method($file);

        if (!$res['success']) {
            $this->error("ERROR: " . $res['error']);
            return Command::FAILURE;
        }

        foreach ($res['details'] as $detail) {
            $this->line(" [✓] {$detail}");
        }

        $this->info("SUCCESS: (Created: {$res['created']}, Updated: {$res['updated']})\n");
        return Command::SUCCESS;
    }

    public function importAll(string $path): int
    {
        $steps = [
            ['file' => '01_companies',        'method' => 'importCompanies'],
            ['file' => '02_branches',         'method' => 'importBranches'],
            ['file' => '03_branch_locations', 'method' => 'importBranchLocations'],
            ['file' => '04_departments',      'method' => 'importDepartments'],
            ['file' => '05_designations',     'method' => 'importDesignations'],
            ['file' => '06_brands',           'method' => 'importBrands'],
            ['file' => '07_asset_categories', 'method' => 'importCategories'],
            ['file' => '08_asset_types',      'method' => 'importAssetTypes'],
            ['file' => '09_item_masters',     'method' => 'importItemMasters'],
            ['file' => '10_vendors',          'method' => 'importVendors'],
        ];

        foreach ($steps as $s) {
            $code = $this->runSingleImport($path, $s['file'], $s['method']);
            if ($code !== Command::SUCCESS) {
                $this->error("Stopping import due to failure in: {$s['file']}");
                return Command::FAILURE;
            }
        }

        $this->info("=========================================");
        $this->info("  ALL 10 MODULES IMPORTED SUCCESSFULLY!  ");
        $this->info("=========================================");
        return Command::SUCCESS;
    }
}
