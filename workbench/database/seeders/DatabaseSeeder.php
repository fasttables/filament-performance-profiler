<?php

namespace Workbench\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Workbench\App\Models\User;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->create(['name' => 'Demo', 'email' => 'demo@example.com', 'password' => Hash::make('password')]);

        $now = now();
        DB::table('suppliers')->insert(collect(range(1, 50))->map(fn (int $i): array => [
            'name' => "Supplier {$i}", 'created_at' => $now, 'updated_at' => $now,
        ])->all());

        $statuses = ['active', 'draft', 'archived'];
        foreach (array_chunk(range(1, 2000), 500) as $chunk) {
            DB::table('products')->insert(array_map(fn (int $i): array => [
                'supplier_id' => ($i % 50) + 1,
                'name' => "Product {$i}",
                'sku' => sprintf('SKU-%05d', $i),
                'status' => $statuses[$i % 3],
                'price' => ($i * 37) % 10000,
                'stock' => ($i * 13) % 500,
                'created_at' => $now->copy()->subMinutes($i),
                'updated_at' => $now,
            ], $chunk));
        }
    }
}
