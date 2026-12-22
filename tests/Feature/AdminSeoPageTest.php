<?php

namespace Tests\Feature;

use App\Livewire\Admin\AdminSeo;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminSeoPageTest extends TestCase
{
    use RefreshDatabase;

    private function adminUser(): User
    {
        Role::findOrCreate('admin');

        $user = User::factory()->create();
        $user->assignRole('admin');

        return $user;
    }

    public function test_guest_is_redirected_from_admin_seo(): void
    {
        $this->get('/admin/seo')->assertRedirect('/login');
    }

    public function test_admin_can_view_seo_analysis_and_filter_issues(): void
    {
        $admin = $this->adminUser();

        $cat = Category::create([
            'name' => 'Necklaces',
            'slug' => 'necklaces',
            'is_active' => true,
        ]);

        Product::create([
            'category_id' => $cat->id,
            'name' => 'Brass Choker Missing SEO',
            'slug' => 'brass-choker-missing-seo',
            'price' => 550,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);

        Product::create([
            'category_id' => $cat->id,
            'name' => 'Complete SEO Product',
            'slug' => 'complete-seo-product',
            'meta_title' => 'Handmade German Silver Earrings — Sundoritoma',
            'meta_description' => 'Shop handcrafted German silver earrings from Sundoritoma with fast home delivery and cash on delivery all over Bangladesh.',
            'price' => 450,
            'stock_quantity' => 5,
            'is_published' => true,
        ]);

        $this->actingAs($admin)
            ->get('/admin/seo')
            ->assertOk()
            ->assertSee('SEO Analysis')
            ->assertSee('Brass Choker Missing SEO')
            ->assertSee('50%');

        Livewire::actingAs($admin)
            ->test(AdminSeo::class)
            ->call('setFilter', 'categories_missing_copy')
            ->assertSee('Necklaces')
            ->assertSee('Missing summary & headline');
    }

    public function test_admin_can_run_pagespeed_check_and_display_scores(): void
    {
        $admin = $this->adminUser();

        Http::fake([
            'https://www.googleapis.com/pagespeedonline/v5/runPagespeed*' => Http::response([
                'lighthouseResult' => [
                    'categories' => [
                        'performance' => ['score' => 0.91],
                        'seo' => ['score' => 0.98],
                        'accessibility' => ['score' => 0.94],
                        'best-practices' => ['score' => 1.0],
                    ],
                    'audits' => [
                        'largest-contentful-paint' => ['displayValue' => '1.8 s'],
                        'first-contentful-paint' => ['displayValue' => '0.9 s'],
                        'cumulative-layout-shift' => ['displayValue' => '0.01'],
                    ],
                ],
            ], 200),
        ]);

        Livewire::actingAs($admin)
            ->test(AdminSeo::class)
            ->set('pageSpeedUrl', 'https://sundoritoma.com')
            ->call('runPageSpeed', strategy: 'mobile')
            ->assertSee('Mobile PageSpeed check updated.')
            ->assertSee('91')
            ->assertSee('98')
            ->assertSee('1.8 s');
    }
}
