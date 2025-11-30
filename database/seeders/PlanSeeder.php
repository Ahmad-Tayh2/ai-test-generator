<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::table('plans')->insert([
            [
                'name' => 'Free',
                'slug' => 'free',
                'price' => 0.00,
                'files_limit' => config('app.free_plan_files_limit', 10),
                'functions_limit' => config('app.free_plan_functions_limit', 50),
                'description' => 'Perfect for trying out the service',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Pro Monthly',
                'slug' => 'pro-monthly',
                'price' => 9.99,
                'files_limit' => config('app.paid_plan_files_limit', 100),
                'functions_limit' => config('app.paid_plan_functions_limit', 500),
                'description' => 'For professional developers and teams',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }
}
