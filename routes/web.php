<?php

use App\Http\Controllers\Admin\AdminAiCandidateFileController;
use App\Http\Controllers\Admin\AdminCustomerExportController;
use App\Http\Controllers\Admin\AdminInboxPricedImageController;
use App\Http\Controllers\Admin\AdminInboxSnapshotController;
use App\Http\Controllers\Admin\AdminOrderCourierStatusController;
use App\Http\Controllers\Admin\AdminOrderPrintController;
use App\Http\Controllers\Admin\AdminOrderSteadfastStatsController;
use App\Http\Controllers\Admin\AdminProductImageFileController;
use App\Http\Controllers\ChannelMessageCropSuggestionController;
use App\Http\Controllers\ChannelMessageImageMatchController;
use App\Http\Controllers\ChannelMessageMediaController;
use App\Http\Controllers\MessengerConversationSyncController;
use App\Http\Controllers\ProductFeedController;
use App\Http\Controllers\ProductImageHashRebuildController;
use App\Http\Controllers\RobotsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StorefrontSearchSuggestController;
use App\Livewire\Admin\AdminAiPromptGroupEdit;
use App\Livewire\Admin\AdminAiPromptGroups;
use App\Livewire\Admin\AdminAiRecentPrompts;
use App\Livewire\Admin\AdminAnalytics;
use App\Livewire\Admin\AdminAnalyticsCategoryRevenue;
use App\Livewire\Admin\AdminAnalyticsCompare;
use App\Livewire\Admin\AdminAnalyticsDetail;
use App\Livewire\Admin\AdminAnalyticsInvestorPitch;
use App\Livewire\Admin\AdminAnalyticsOrderedDelivered;
use App\Livewire\Admin\AdminAnalyticsOrdersWithCosts;
use App\Livewire\Admin\AdminAnalyticsPnl;
use App\Livewire\Admin\AdminAreaEdit;
use App\Livewire\Admin\AdminAreas;
use App\Livewire\Admin\AdminBackups;
use App\Livewire\Admin\AdminCategories;
use App\Livewire\Admin\AdminCategoryEdit;
use App\Livewire\Admin\AdminCities;
use App\Livewire\Admin\AdminCityEdit;
use App\Livewire\Admin\AdminCouponEdit;
use App\Livewire\Admin\AdminCoupons;
use App\Livewire\Admin\AdminCourierEdit;
use App\Livewire\Admin\AdminCouriers;
use App\Livewire\Admin\AdminCustomerShow;
use App\Livewire\Admin\AdminDashboard;
use App\Livewire\Admin\AdminDesignStudio;
use App\Livewire\Admin\AdminExpenses;
use App\Livewire\Admin\AdminHeroSlideEdit;
use App\Livewire\Admin\AdminHeroSlides;
use App\Livewire\Admin\AdminInbox;
use App\Livewire\Admin\AdminInboxAutomations;
use App\Livewire\Admin\AdminInboxQuickReplies;
use App\Livewire\Admin\AdminIssues;
use App\Livewire\Admin\AdminMaterialEdit;
use App\Livewire\Admin\AdminMaterials;
use App\Livewire\Admin\AdminOrderForm;
use App\Livewire\Admin\AdminOrders;
use App\Livewire\Admin\AdminOrderShow;
use App\Livewire\Admin\AdminProductEdit;
use App\Livewire\Admin\AdminProductImageHashes;
use App\Livewire\Admin\AdminProducts;
use App\Livewire\Admin\AdminProductShow;
use App\Livewire\Admin\AdminProductTags;
use App\Livewire\Admin\AdminResellers;
use App\Livewire\Admin\AdminReviews;
use App\Livewire\Admin\AdminSalesByMonth;
use App\Livewire\Admin\AdminSeo;
use App\Livewire\Admin\AdminSitemap;
use App\Livewire\Admin\AdminSocialPosts;
use App\Livewire\Admin\AdminSocialPostsCreate;
use App\Livewire\Admin\AdminSocialPostsEdit;
use App\Livewire\Admin\AdminSocialPostsShow;
use App\Livewire\Admin\AdminSteadfastWebhooks;
use App\Livewire\Admin\AdminUserEdit;
use App\Livewire\Admin\AdminUsers;
use App\Livewire\PublicInvestorPitch;
use App\Livewire\PublicProductShare;
use App\Livewire\PublicSharedCart;
use App\Livewire\Reseller\ResellerCatalog;
use App\Livewire\Reseller\ResellerDashboard;
use App\Livewire\Reseller\ResellerOrderCreate;
use App\Livewire\Reseller\ResellerOrders;
use App\Livewire\Reseller\ResellerOrderShow;
use App\Livewire\Reseller\ResellerWallet;
use App\Livewire\ResellerProgramPage;
use App\Livewire\StorefrontAccount;
use App\Livewire\StorefrontCart;
use App\Livewire\StorefrontCategory;
use App\Livewire\StorefrontChangePassword;
use App\Livewire\StorefrontCheckout;
use App\Livewire\StorefrontForgotPassword;
use App\Livewire\StorefrontHome;
use App\Livewire\StorefrontLogin;
use App\Livewire\StorefrontOrderConfirmation;
use App\Livewire\StorefrontOrderDetail;
use App\Livewire\StorefrontOrderHistory;
use App\Livewire\StorefrontPage;
use App\Livewire\StorefrontProduct;
use App\Livewire\StorefrontProfile;
use App\Livewire\StorefrontRegister;
use App\Livewire\StorefrontResetPassword;
use App\Livewire\StorefrontSearch;
use App\Livewire\StorefrontShop;
use App\Livewire\StorefrontSocialPostShow;
use App\Livewire\StorefrontWishlist;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Backup\DatabaseDumperService;
use App\Support\AdminAccess;
use App\Support\OrderPrintSlip;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

Route::get('/robots.txt', RobotsController::class)->name('robots');
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');
Route::get('/feeds/google-merchant.xml', [ProductFeedController::class, 'googleMerchant'])->name('feeds.google-merchant');
Route::get('/feeds/meta-catalog.xml', [ProductFeedController::class, 'metaCatalog'])->name('feeds.meta-catalog');

/**
 * Short-lived signed JSON for the Android OTG POS printer app.
 * No session cookie required — opened via sundoritoma://print?slips_url=...
 */
Route::get('/print-slips', function (Request $request) {
    $ids = collect(explode(',', (string) $request->query('ids', '')))
        ->map(fn ($id) => (int) trim($id))
        ->filter(fn (int $id) => $id > 0)
        ->unique()
        ->values();

    abort_if($ids->isEmpty(), 404);

    $slips = OrderPrintSlip::collectionFromIds($ids);

    abort_if($slips === [], 404);

    return response()
        ->json([
            'slips' => $slips,
            'cut_after_each' => true,
        ])
        ->header('Cache-Control', 'no-store');
})->middleware('signed')->name('print-slips');

Route::get('/sitemaps/{file}', [SitemapController::class, 'child'])
    ->where('file', '[A-Za-z0-9._-]+\.xml')
    ->name('sitemap.child');
Route::get('/internal/sitemap/rebuild', [SitemapController::class, 'rebuild'])->name('sitemap.rebuild');
Route::get('/internal/product-image-hashes/rebuild', ProductImageHashRebuildController::class)
    ->name('product-image-hashes.rebuild');
Route::get('/internal/messenger/sync-conversations', MessengerConversationSyncController::class)
    ->name('messenger.sync-conversations');

Route::get('/', StorefrontHome::class)->name('home');
Route::get('/category/{category:slug}', StorefrontCategory::class)->name('category.show');
Route::get('/product/{product:slug}', StorefrontProduct::class)->name('product.show');
Route::get('/shop', StorefrontShop::class)->name('shop');
Route::get('/search', StorefrontSearch::class)->name('search');
Route::get('/search/suggest', StorefrontSearchSuggestController::class)->name('search.suggest');
Route::get('/cart', StorefrontCart::class)->name('cart');
Route::get('/checkout', StorefrontCheckout::class)->name('checkout');
Route::get('/checkout/confirmation/{order}', StorefrontOrderConfirmation::class)->name('checkout.confirmation');
Route::get('/page/{page:slug}', StorefrontPage::class)->name('page.show');
Route::get('/share/products/{token}', PublicProductShare::class)
    ->where('token', '[A-Za-z0-9]{32,64}')
    ->name('share.products');
Route::get('/share/cart/{token}', PublicSharedCart::class)
    ->where('token', '[A-Za-z0-9]{32,64}')
    ->name('share.cart');
Route::get('/share/investor-pitch/{token}', PublicInvestorPitch::class)
    ->where('token', '[A-Za-z0-9]{32,64}')
    ->name('share.investor-pitch');
Route::get('/social-post/{socialPost}', StorefrontSocialPostShow::class)
    ->whereNumber('socialPost')
    ->name('social-post.show');

Route::middleware('guest')->group(function () {
    Route::get('/register', StorefrontRegister::class)->name('register');
    Route::get('/login', StorefrontLogin::class)->name('login');
    Route::get('/forgot-password', StorefrontForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', StorefrontResetPassword::class)->name('password.reset');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('home');
    })->name('logout');

    Route::get('/account', StorefrontAccount::class)->name('account');
    Route::get('/account/profile', StorefrontProfile::class)->name('account.profile');
    Route::get('/account/password', StorefrontChangePassword::class)->name('account.password');
    Route::get('/account/orders', StorefrontOrderHistory::class)->name('account.orders');
    Route::get('/account/orders/{order}', StorefrontOrderDetail::class)->name('account.orders.show');
    Route::get('/account/wishlist', StorefrontWishlist::class)->name('account.wishlist');
});

Route::get('/reseller-program', ResellerProgramPage::class)->name('reseller.program');

Route::middleware(['auth', 'role:reseller'])->prefix('reseller')->name('reseller.')->group(function () {
    Route::get('/', ResellerDashboard::class)->name('dashboard');
    Route::get('/catalog', ResellerCatalog::class)->name('catalog');
    Route::get('/orders/progress', ResellerOrders::class)->defaults('segment', 'progress')->name('orders.progress');
    Route::get('/orders/history', ResellerOrders::class)->defaults('segment', 'history')->name('orders.history');
    Route::get('/orders/create', ResellerOrderCreate::class)->name('orders.create');
    Route::get('/orders/{order}', ResellerOrderShow::class)->name('orders.show');
    Route::get('/wallet', ResellerWallet::class)->name('wallet');
});

Route::middleware(['auth', 'role:admin|dev|moderator'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminDashboard::class)->name('dashboard');

    Route::redirect('/orders', '/admin/orders/new');
    Route::get('/orders/new', AdminOrders::class)->defaults('segment', 'new')->name('orders.new');
    Route::get('/orders/print-selected', function (Request $request) {
        $ids = collect(explode(',', (string) $request->query('ids', '')))
            ->map(fn ($id) => (int) trim($id))
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        abort_if($ids->isEmpty(), 404);

        $orders = Order::query()
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(fn (Order $order) => $ids->search($order->id))
            ->values();

        abort_if($orders->isEmpty(), 404);

        foreach ($orders as $order) {
            AdminAccess::ensureCanViewOrder($order);
        }

        $slipsUrl = URL::temporarySignedRoute(
            'print-slips',
            now()->addMinutes(30),
            ['ids' => $ids->implode(',')],
        );
        $otgDeepLink = 'sundoritoma://print?slips_url='.rawurlencode($slipsUrl);

        return response()
            ->view('admin.orders-print-selected', [
                'orders' => $orders,
                'otgDeepLink' => $otgDeepLink,
                'slipsUrl' => $slipsUrl,
            ])
            ->header('Cache-Control', 'no-store');
    })->name('orders.print-selected');
    Route::get('/orders/{order}/print', AdminOrderPrintController::class)
        ->whereNumber('order')
        ->name('orders.print');
    Route::get('/orders/{order}', AdminOrderShow::class)->whereNumber('order')->name('orders.show');

    Route::middleware('role:admin|dev')->group(function () {
        Route::get('/inbox', AdminInbox::class)->name('inbox');
        Route::get('/inbox/c/{thread}', AdminInbox::class)->whereNumber('thread')->name('inbox.thread');
        Route::get('/inbox/quick-replies', AdminInboxQuickReplies::class)->name('inbox.quick-replies');
        Route::get('/inbox/automations', AdminInboxAutomations::class)->name('inbox.automations');
        Route::get('/inbox/media/{message}', ChannelMessageMediaController::class)
            ->whereNumber('message')
            ->name('inbox.media');
        Route::get('/inbox/media/{message}/file/{file}', ChannelMessageMediaController::class)
            ->whereNumber('message')
            ->where('file', '[A-Za-z0-9._-]+')
            ->name('inbox.media.file');
        Route::get('/inbox/media/{message}/crop-suggestion', ChannelMessageCropSuggestionController::class)
            ->whereNumber('message')
            ->name('inbox.crop-suggestion');
        Route::post('/inbox/media/{message}/match', ChannelMessageImageMatchController::class)
            ->whereNumber('message')
            ->name('inbox.image-match');
        Route::post('/inbox/send-priced-image', AdminInboxPricedImageController::class)
            ->name('inbox.send-priced-image');
        Route::get('/inbox/snapshot', AdminInboxSnapshotController::class)
            ->name('inbox.snapshot');
        Route::get('/issues', AdminIssues::class)->name('issues.index');
        Route::get('/orders/draft-ai', AdminOrders::class)->defaults('segment', 'draft-ai')->name('orders.draft-ai');
        Route::get('/orders/dispatched', AdminOrders::class)->defaults('segment', 'dispatched')->name('orders.dispatched');
        Route::get('/orders/delivered', AdminOrders::class)->defaults('segment', 'delivered')->name('orders.delivered');
        Route::get('/orders/cancel-return', AdminOrders::class)->defaults('segment', 'cancel-return')->name('orders.cancel-return');
        Route::get('/orders/return-pending', AdminOrders::class)->defaults('segment', 'return-pending')->name('orders.return-pending');
        Route::get('/orders/all', AdminOrders::class)->defaults('segment', 'all')->name('orders.all');
        Route::post('/orders/live-courier-status', AdminOrderCourierStatusController::class)->name('orders.live-courier-status');
        Route::post('/orders/steadfast-stats', AdminOrderSteadfastStatsController::class)->name('orders.steadfast-stats');
        Route::get('/orders/create', AdminOrderForm::class)->name('orders.create');
        Route::get('/orders/{order}/edit', AdminOrderForm::class)->whereNumber('order')->name('orders.edit');
        Route::get('/products', AdminProducts::class)->name('products');
        Route::get('/products/create', AdminProductEdit::class)->name('products.create');
        Route::get('/products/{product:id}/performance', function (Product $product) {
            return redirect()->route('admin.products.show', $product);
        })->whereNumber('product')->name('products.performance');
        Route::get('/products/{product:id}/edit', AdminProductEdit::class)->name('products.edit');
        Route::get('/products/ai-candidates/{candidate}', AdminAiCandidateFileController::class)
            ->where('candidate', '[A-Za-z0-9-]{8,64}')
            ->name('products.ai-candidate');
        Route::get('/products/{product:id}/images/{image}/raw', AdminProductImageFileController::class)
            ->whereNumber('image')
            ->name('products.images.raw');
        Route::get('/products/{product:id}', AdminProductShow::class)->whereNumber('product')->name('products.show');
        Route::get('/categories', AdminCategories::class)->name('categories');
        Route::get('/categories/create', AdminCategoryEdit::class)->name('categories.create');
        Route::get('/categories/{category}/edit', AdminCategoryEdit::class)->name('categories.edit');
        Route::get('/materials', AdminMaterials::class)->name('materials');
        Route::get('/design-studio', AdminDesignStudio::class)->name('design-studio');
        Route::get('/tags', AdminProductTags::class)->name('tags');
        Route::get('/materials/create', AdminMaterialEdit::class)->name('materials.create');
        Route::get('/materials/{material}/edit', AdminMaterialEdit::class)->name('materials.edit');
        Route::get('/ai-prompts', AdminAiPromptGroups::class)->name('ai-prompts');
        Route::get('/ai-prompts/recent', AdminAiRecentPrompts::class)->name('ai-prompts.recent');
        Route::get('/ai-prompts/create', AdminAiPromptGroupEdit::class)->name('ai-prompts.create');
        Route::get('/ai-prompts/{group}/edit', AdminAiPromptGroupEdit::class)->name('ai-prompts.edit');
        Route::get('/coupons', AdminCoupons::class)->name('coupons');
        Route::get('/coupons/create', AdminCouponEdit::class)->name('coupons.create');
        Route::get('/coupons/{coupon}/edit', AdminCouponEdit::class)->name('coupons.edit');
        Route::get('/hero-slides', AdminHeroSlides::class)->name('hero-slides');
        Route::get('/hero-slides/create', AdminHeroSlideEdit::class)->name('hero-slides.create');
        Route::get('/hero-slides/{slide}/edit', AdminHeroSlideEdit::class)->name('hero-slides.edit');
        Route::get('/couriers', AdminCouriers::class)->name('couriers');
        Route::get('/couriers/webhooks', AdminSteadfastWebhooks::class)->name('couriers.webhooks');
        Route::get('/couriers/create', AdminCourierEdit::class)->name('couriers.create');
        Route::get('/couriers/{courier}/edit', AdminCourierEdit::class)->name('couriers.edit');
        Route::get('/cities', AdminCities::class)->name('cities');
        Route::get('/cities/create', AdminCityEdit::class)->name('cities.create');
        Route::get('/cities/{city}/edit', AdminCityEdit::class)->name('cities.edit');
        Route::get('/areas', AdminAreas::class)->name('areas');
        Route::get('/areas/create', AdminAreaEdit::class)->name('areas.create');
        Route::get('/areas/{area}/edit', AdminAreaEdit::class)->name('areas.edit');
        Route::get('/reviews', AdminReviews::class)->name('reviews');
        Route::redirect('/users', '/admin/users/customers');
        Route::get('/users/customers', AdminUsers::class)->defaults('segment', 'customers')->name('users.customers');
        Route::get('/users/customers/export/{token}', AdminCustomerExportController::class)
            ->whereUuid('token')
            ->name('users.customers.export');
        Route::get('/users/moderators', AdminUsers::class)->defaults('segment', 'moderators')->name('users.moderators');
        Route::get('/users/resellers', AdminResellers::class)->name('users.resellers');
        Route::get('/users/resellers/{reseller}', AdminResellers::class)->whereNumber('reseller')->name('users.resellers.show');
        Route::get('/users/admins', AdminUsers::class)->defaults('segment', 'admins')->name('users.admins');
        Route::get('/users/create', AdminUserEdit::class)->name('users.create');
        Route::get('/customers/{user}', AdminCustomerShow::class)->whereNumber('user')->name('customers.show');
        Route::get('/users/{user}/edit', AdminUserEdit::class)->whereNumber('user')->name('users.edit');
        Route::get('/analytics', AdminAnalytics::class)->name('analytics');
        Route::get('/analytics/pnl', AdminAnalyticsPnl::class)->name('analytics.pnl');
        Route::get('/analytics/orders-with-costs', AdminAnalyticsOrdersWithCosts::class)->name('analytics.orders-with-costs');
        Route::get('/analytics/ordered-delivered', AdminAnalyticsOrderedDelivered::class)->name('analytics.ordered-delivered');
        Route::get('/analytics/category-revenue', AdminAnalyticsCategoryRevenue::class)->name('analytics.category-revenue');
        Route::get('/analytics/compare', AdminAnalyticsCompare::class)->name('analytics.compare');
        Route::get('/analytics/investor-pitch', AdminAnalyticsInvestorPitch::class)->name('analytics.investor-pitch');
        Route::get('/analytics/{year}/{month}/{metric}', AdminAnalyticsDetail::class)
            ->whereNumber('year')
            ->whereNumber('month')
            ->where('metric', 'revenue|direct|indirect|profit')
            ->name('analytics.detail');
        Route::get('/expenses', AdminExpenses::class)->name('expenses');
        Route::get('/reports/sales-by-month', AdminSalesByMonth::class)->name('reports.sales-by-month');
        Route::get('/seo', AdminSeo::class)->name('seo');
        Route::get('/sitemap', AdminSitemap::class)->name('sitemap');
        Route::get('/backups', AdminBackups::class)->name('backups');
        Route::get('/backups/download/{filename}', function (string $filename, DatabaseDumperService $dumper) {
            $safe = basename($filename);
            abort_unless($safe === $filename && str_ends_with($safe, '.sql.gz'), 404);

            $path = $dumper->backupDirectory().DIRECTORY_SEPARATOR.$safe;
            abort_unless(is_file($path), 404);

            return response()->download($path, $safe, [
                'Content-Type' => 'application/gzip',
            ]);
        })->where('filename', '[A-Za-z0-9._-]+')->name('backups.download');
        Route::get('/image-hashes', AdminProductImageHashes::class)->name('image-hashes');
        Route::get('/social-posts', AdminSocialPosts::class)->name('social-posts');
        Route::get('/social-posts/create', AdminSocialPostsCreate::class)->name('social-posts.create');
        Route::get('/social-posts/{socialPost}/edit', AdminSocialPostsEdit::class)
            ->whereNumber('socialPost')
            ->name('social-posts.edit');
        Route::get('/social-posts/{socialPost}', AdminSocialPostsShow::class)
            ->whereNumber('socialPost')
            ->name('social-posts.show');
    });
});

if (app()->isLocal()) {
    Route::get('/dev-login', function () {
        $user = User::role('admin')->first();
        if ($user) {
            Auth::login($user);

            return redirect(request('to', '/admin/inbox?conversation=6036'));
        }

        return 'No admin found';
    });
}
