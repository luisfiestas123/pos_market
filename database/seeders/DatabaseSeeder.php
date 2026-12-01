<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // RUC de pruebas SUNAT beta
        $company = Company::create([
            'ruc' => '20000000001',
            'legal_name' => 'MI EMPRESA S.A.C.',
            'trade_name' => 'Mi Bodega',
            'address' => 'AV. EJEMPLO 123',
            'ubigeo' => '150101',
            'department' => 'LIMA', 'province' => 'LIMA', 'district' => 'LIMA',
            'sol_user' => 'MODDATOS',
            'sol_password' => 'moddatos',
            'certificate_path' => 'certs/beta.pem', // ver README (certificado de prueba)
            'sunat_env' => 'beta',
        ]);

        $branch = Branch::create([
            'company_id' => $company->id, 'code' => '0000', 'name' => 'Principal',
        ]);

        foreach ([['ticket', 'T001'], ['boleta', 'B001'], ['factura', 'F001']] as [$type, $series]) {
            DocumentSeries::create([
                'branch_id' => $branch->id, 'document_type' => $type, 'series' => $series,
            ]);
        }

        User::create([
            'branch_id' => $branch->id,
            'name' => 'Administrador',
            'email' => 'admin@example.com',
            'password' => 'password', // se hashea por el cast
            'role' => UserRole::Admin,
        ]);

        Category::create(['name' => 'General']);

        // Cliente genérico para boletas < S/ 700
        Customer::create(['doc_type' => '0', 'doc_number' => null, 'name' => 'CLIENTES VARIOS']);
    }
}
