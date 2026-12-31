<?php

use App\Http\Controllers\Admin\CompanyController as AdminCompanyController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\LegalController as AdminLegalController;
use App\Http\Controllers\Admin\MobileAppReleaseController as AdminMobileAppReleaseController;
use App\Http\Controllers\Admin\PaymentRequisiteController as AdminPaymentRequisiteController;
use App\Http\Controllers\Admin\RuleUpdateController as AdminRuleUpdateController;
use App\Http\Controllers\Admin\TariffController as AdminTariffController;
use App\Http\Controllers\BroadcastController;
use App\Http\Controllers\ChatDistributionController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientFieldDefinitionController;
use App\Http\Controllers\ClientSourceReportController;
use App\Http\Controllers\CommentsController;
use App\Http\Controllers\CommercialProposalController;
use App\Http\Controllers\CompanyExpenseController;
use App\Http\Controllers\CompanyProfileController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\DevicePushTokenController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\FunnelController;
use App\Http\Controllers\GoogleOAuthController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\MessengerController;
use App\Http\Controllers\MessengerQuickReplyController;
use App\Http\Controllers\MessengerTaskController;
use App\Http\Controllers\MetaOAuthController;
use App\Http\Controllers\MetaWebhookController;
use App\Http\Controllers\MobileAppController;
use App\Http\Controllers\MobileAppPageController;
use App\Http\Controllers\PipelineController;
use App\Http\Controllers\PipelineTunnelController;
use App\Http\Controllers\PositionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RuleUpdateController;
use App\Http\Controllers\ShopSaleController;
use App\Http\Controllers\StageController;
use App\Http\Controllers\StageTunnelController;
use App\Http\Controllers\TariffController;
use App\Http\Controllers\TelegramManagerWebhookController;
use App\Http\Controllers\TelegramMiniAppController;
use App\Http\Controllers\TelegramSupportMiniAppController;
use App\Http\Controllers\TelegramSupportProgrammerMiniAppController;
use App\Http\Controllers\TelegramSupportWebhookController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\WappiErfoxWebhookController;
use App\Http\Controllers\WappiOutboundMediaController;
use App\Http\Controllers\WappiWebhookController;
use App\Http\Controllers\WebPushController;
use App\Models\Tariff;
use App\Support\PlatformLegalDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/webhooks/meta', [MetaWebhookController::class, 'verify'])->name('webhooks.meta.verify');
Route::post('/webhooks/meta', [MetaWebhookController::class, 'handle'])->name('webhooks.meta.handle');
Route::post('/webhooks/wappi', [WappiWebhookController::class, 'handle'])->name('webhooks.wappi.handle');
Route::post('/webhooks/wappi-erfox', [WappiErfoxWebhookController::class, 'handle'])->name('webhooks.wappi-erfox.handle');
Route::post('/webhooks/telegram/{secret}', [TelegramWebhookController::class, 'handle'])
    ->where('secret', '[a-zA-Z0-9]+')
    ->name('webhooks.telegram.handle');
Route::post('/webhooks/telegram-manager/{secret}', [TelegramManagerWebhookController::class, 'handle'])
    ->where('secret', '[a-zA-Z0-9_-]+')
    ->name('webhooks.telegram-manager.handle');
Route::post('/webhooks/telegram-support/{secret}', [TelegramSupportWebhookController::class, 'handle'])
    ->where('secret', '[a-zA-Z0-9_-]+')
    ->name('webhooks.telegram-support.handle');

Route::get('/tma', [TelegramMiniAppController::class, 'entry'])->name('tma.entry');
Route::post('/tma/auth', [TelegramMiniAppController::class, 'auth'])->name('tma.auth');
Route::get('/app', [MobileAppController::class, 'entry'])->name('mobile.app.entry');
Route::get('/mobile-app', [MobileAppPageController::class, 'index'])->name('mobile-app.index');
Route::get('/mobile-app/download', [MobileAppPageController::class, 'download'])->name('mobile-app.download');
Route::get('/tma/support', [TelegramSupportMiniAppController::class, 'entry'])->name('tma.support.entry');
Route::post('/tma/support/bootstrap', [TelegramSupportMiniAppController::class, 'bootstrap'])->name('tma.support.bootstrap');
Route::post('/tma/support/apply', [TelegramSupportMiniAppController::class, 'apply'])->name('tma.support.apply');

Route::post('/tma/support/programmer/counts', [TelegramSupportProgrammerMiniAppController::class, 'counts'])->name('tma.support.programmer.counts');
Route::post('/tma/support/programmer/applications', [TelegramSupportProgrammerMiniAppController::class, 'applications'])->name('tma.support.programmer.applications');
Route::post('/tma/support/programmer/applications/{supportClient}/accept', [TelegramSupportProgrammerMiniAppController::class, 'accept'])->name('tma.support.programmer.applications.accept');
Route::post('/tma/support/programmer/applications/{supportClient}/reject', [TelegramSupportProgrammerMiniAppController::class, 'reject'])->name('tma.support.programmer.applications.reject');
Route::post('/tma/support/programmer/applications/{supportClient}/projects', [TelegramSupportProgrammerMiniAppController::class, 'updateProjects'])->name('tma.support.programmer.applications.projects');
Route::post('/tma/support/programmer/applications/{supportClient}/block', [TelegramSupportProgrammerMiniAppController::class, 'block'])->name('tma.support.programmer.applications.block');
Route::post('/tma/support/programmer/applications/{supportClient}/unblock', [TelegramSupportProgrammerMiniAppController::class, 'unblock'])->name('tma.support.programmer.applications.unblock');
Route::post('/tma/support/programmer/projects', [TelegramSupportProgrammerMiniAppController::class, 'projects'])->name('tma.support.programmer.projects');
Route::post('/tma/support/programmer/projects/store', [TelegramSupportProgrammerMiniAppController::class, 'storeProject'])->name('tma.support.programmer.projects.store');
Route::post('/tma/support/programmer/projects/{project}', [TelegramSupportProgrammerMiniAppController::class, 'updateProject'])->name('tma.support.programmer.projects.update');
Route::delete('/tma/support/programmer/projects/{project}', [TelegramSupportProgrammerMiniAppController::class, 'destroyProject'])->name('tma.support.programmer.projects.destroy');
Route::post('/tma/support/programmer/inbox', [TelegramSupportProgrammerMiniAppController::class, 'inbox'])->name('tma.support.programmer.inbox');
Route::post('/tma/support/programmer/inbox/{project}', [TelegramSupportProgrammerMiniAppController::class, 'inboxShow'])->name('tma.support.programmer.inbox.show');
Route::post('/tma/support/programmer/messages/{message}/reply', [TelegramSupportProgrammerMiniAppController::class, 'reply'])->name('tma.support.programmer.messages.reply');
Route::post('/tma/support/programmer/messages/{message}/complete', [TelegramSupportProgrammerMiniAppController::class, 'complete'])->name('tma.support.programmer.messages.complete');
Route::delete('/tma/support/programmer/messages/{message}', [TelegramSupportProgrammerMiniAppController::class, 'destroyMessage'])->name('tma.support.programmer.messages.destroy');
Route::get('/tma/support/programmer/messages/{message}/media', [TelegramSupportProgrammerMiniAppController::class, 'media'])
    ->middleware('signed')
    ->name('tma.support.programmer.messages.media');

Route::get('/media/wappi-outbound/{filename}', [WappiOutboundMediaController::class, 'show'])
    ->where('filename', '[a-zA-Z0-9._-]+')
    ->name('wappi.outbound-media');

$activePublicTariffs = function () {
    return Tariff::query()
        ->where('is_active', true)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get()
        ->map(fn (Tariff $tariff) => [
            'id' => $tariff->id,
            'name' => $tariff->name,
            'price' => (float) $tariff->price,
            'original_price' => $tariff->original_price !== null ? (float) $tariff->original_price : null,
            'duration_days' => $tariff->duration_days,
            'is_free' => (bool) $tariff->is_free,
            'max_employees' => $tariff->max_employees,
        ]);
};

Route::get('/', function () use ($activePublicTariffs) {
    $tariffs = $activePublicTariffs();

    $legal = PlatformLegalDetails::forFrontend();

    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'appName' => config('app.name'),
        'tariffs' => $tariffs,
        'contacts' => [
            'email' => $legal['contact_email'],
            'phone' => $legal['contact_phone'],
        ],
    ]);
});

Route::get('/pricing', function () use ($activePublicTariffs) {
    return Inertia::render('PublicTariffs', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'tariffs' => $activePublicTariffs(),
    ]);
})->name('pricing');

Route::get('/privacy', function () {
    $supportBot = ltrim((string) config('services.telegram.support_bot_username', 'ErlanProtask_bot'), '@');

    return Inertia::render('Privacy', [
        'appName' => config('app.name'),
        'supportTelegramUsername' => $supportBot !== '' ? $supportBot : 'ErlanProtask_bot',
        'newsGroupUrl' => config('services.telegram.news_group_url', 'https://t.me/+XAExfDN7j8Q1NWRi'),
    ]);
})->name('privacy');

Route::get('/legal', function () {
    return Inertia::render('Legal', [
        'legal' => PlatformLegalDetails::forFrontend(),
    ]);
})->name('legal');

Route::get('/terms', function () {
    $supportBot = ltrim((string) config('services.telegram.support_bot_username', 'ErlanProtask_bot'), '@');

    return Inertia::render('Terms', [
        'appName' => config('app.name'),
        'supportTelegramUsername' => $supportBot !== '' ? $supportBot : 'ErlanProtask_bot',
        'newsGroupUrl' => config('services.telegram.news_group_url', 'https://t.me/+XAExfDN7j8Q1NWRi'),
    ]);
})->name('terms');

Route::get('/updates', [RuleUpdateController::class, 'index'])->name('updates.index');
Route::get('/updates/{ruleUpdate}', [RuleUpdateController::class, 'show'])->name('updates.show');

Route::middleware(['auth', 'verified', 'platform.admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::resource('tariffs', AdminTariffController::class)->except(['show']);
        Route::get('companies', [AdminCompanyController::class, 'index'])->name('companies.index');
        Route::get('companies/{company}', [AdminCompanyController::class, 'show'])->name('companies.show');
        Route::put('companies/{company}', [AdminCompanyController::class, 'update'])->name('companies.update');
        Route::post('companies/{company}/block', [AdminCompanyController::class, 'block'])->name('companies.block');
        Route::post('companies/{company}/unblock', [AdminCompanyController::class, 'unblock'])->name('companies.unblock');
        Route::delete('companies/{company}', [AdminCompanyController::class, 'destroy'])->name('companies.destroy');
        Route::get('payment-requisites', [AdminPaymentRequisiteController::class, 'edit'])->name('payment-requisites.edit');
        Route::post('payment-requisites', [AdminPaymentRequisiteController::class, 'update'])->name('payment-requisites.update');
        Route::get('mobile-app', [AdminMobileAppReleaseController::class, 'edit'])->name('mobile-app.edit');
        Route::post('mobile-app', [AdminMobileAppReleaseController::class, 'update'])->name('mobile-app.update');
        Route::get('legal', [AdminLegalController::class, 'edit'])->name('legal.edit');
        Route::put('legal', [AdminLegalController::class, 'update'])->name('legal.update');
        Route::get('rule-updates', [AdminRuleUpdateController::class, 'index'])->name('rule-updates.index');
        Route::get('rule-updates/create', [AdminRuleUpdateController::class, 'create'])->name('rule-updates.create');
        Route::post('rule-updates', [AdminRuleUpdateController::class, 'store'])->name('rule-updates.store');
    });

Route::middleware(['auth', 'verified', 'company', 'tenant', 'page.access'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::resource('clients', ClientController::class)->except(['show']);

    Route::get('/messenger', [MessengerController::class, 'index'])->name('messenger.index');
    Route::get('/messenger/conversation-list', [MessengerController::class, 'listConversations'])->name('messenger.conversations.list');
    Route::get('/messenger/updates', [MessengerController::class, 'updates'])->name('messenger.updates');
    Route::get('/messenger/unread-count', [MessengerController::class, 'unreadCount'])->name('messenger.unread-count');
    Route::get('/messenger/conversations/{conversation}', [MessengerController::class, 'showConversation'])
        ->name('messenger.conversations.show');
    Route::post('/messenger/sync', [MessengerController::class, 'sync'])->name('messenger.sync');
    Route::delete('/messenger/conversations', [MessengerController::class, 'clearAll'])->name('messenger.clear');
    Route::post('/messenger/ai-improve', [MessengerController::class, 'improveWithAi'])->name('messenger.ai-improve');
    Route::post('/messenger/conversations/{conversation}/ai-reply', [MessengerController::class, 'suggestReply'])->name('messenger.ai-reply');
    Route::post('/device-tokens', [DevicePushTokenController::class, 'store'])->name('device-tokens.store');
    Route::delete('/device-tokens', [DevicePushTokenController::class, 'destroy'])->name('device-tokens.destroy');
    Route::get('/web-push/public-key', [WebPushController::class, 'publicKey'])->name('web-push.public-key');
    Route::post('/web-push/subscriptions', [WebPushController::class, 'store'])->name('web-push.subscriptions.store');
    Route::delete('/web-push/subscriptions', [WebPushController::class, 'destroy'])->name('web-push.subscriptions.destroy');
    Route::get('/comments', [CommentsController::class, 'index'])->name('comments.index');
    Route::post('/comments/sync', [CommentsController::class, 'sync'])->name('comments.sync');
    Route::post('/comments/{comment}/reply', [CommentsController::class, 'reply'])->name('comments.reply');
    Route::get('/client-fields', [ClientFieldDefinitionController::class, 'index'])->name('client-fields.index');
    Route::get('/client-fields/export', [ClientFieldDefinitionController::class, 'export'])->name('client-fields.export');
    Route::post('/client-fields', [ClientFieldDefinitionController::class, 'store'])->name('client-fields.store');
    Route::post('/client-fields/batch', [ClientFieldDefinitionController::class, 'storeBatch'])->name('client-fields.store-batch');
    Route::put('/client-fields/{clientFieldDefinition}', [ClientFieldDefinitionController::class, 'update'])->name('client-fields.update');
    Route::delete('/client-fields/{clientFieldDefinition}', [ClientFieldDefinitionController::class, 'destroy'])->name('client-fields.destroy');
    Route::get('/client-sources', [ClientSourceReportController::class, 'index'])->name('client-sources.index');
    Route::get('/messenger/quick-replies', [MessengerQuickReplyController::class, 'index'])->name('messenger.quick-replies.index');
    Route::post('/messenger/quick-replies', [MessengerQuickReplyController::class, 'store'])->name('messenger.quick-replies.store');
    Route::post('/messenger/quick-replies/import', [MessengerQuickReplyController::class, 'import'])->name('messenger.quick-replies.import');
    Route::get('/messenger/quick-replies/sample', [MessengerQuickReplyController::class, 'sample'])->name('messenger.quick-replies.sample');
    Route::post('/messenger/quick-replies/folders', [MessengerQuickReplyController::class, 'storeFolder'])->name('messenger.quick-replies.folders.store');
    Route::put('/messenger/quick-replies/folders/{folder}', [MessengerQuickReplyController::class, 'updateFolder'])->name('messenger.quick-replies.folders.update');
    Route::delete('/messenger/quick-replies/folders/{folder}', [MessengerQuickReplyController::class, 'destroyFolder'])->name('messenger.quick-replies.folders.destroy');
    Route::patch('/messenger/quick-replies/{quickReply}/folder', [MessengerQuickReplyController::class, 'move'])->name('messenger.quick-replies.move');
    Route::get('/messenger/quick-replies/{quickReply}/attachment', [MessengerQuickReplyController::class, 'attachment'])->name('messenger.quick-replies.attachment');
    Route::put('/messenger/quick-replies/{quickReply}', [MessengerQuickReplyController::class, 'update'])->name('messenger.quick-replies.update');
    Route::delete('/messenger/quick-replies/{quickReply}', [MessengerQuickReplyController::class, 'destroy'])->name('messenger.quick-replies.destroy');
    Route::post('/messenger/conversations/{conversation}/messages', [MessengerController::class, 'send'])->name('messenger.send');
    Route::get('/messenger/conversations/{conversation}/whatsapp-templates', [MessengerController::class, 'whatsappTemplates'])
        ->name('messenger.whatsapp-templates');
    Route::post('/messenger/conversations/{conversation}/whatsapp-template', [MessengerController::class, 'sendWhatsappTemplate'])
        ->name('messenger.whatsapp-template.send');
    Route::post('/messenger/conversations/{conversation}/client', [MessengerController::class, 'saveClient'])->name('messenger.save-client');
    Route::post('/messenger/conversations/{conversation}/mark-unread', [MessengerController::class, 'markUnread'])->name('messenger.mark-unread');
    Route::delete('/messenger/conversations/{conversation}/messages', [MessengerController::class, 'clearConversationMessages'])->name('messenger.conversations.clear');
    Route::post('/messenger/conversations/{conversation}/archive', [MessengerController::class, 'archiveConversation'])->name('messenger.conversations.archive');
    Route::delete('/messenger/conversations/{conversation}/archive', [MessengerController::class, 'unarchiveConversation'])->name('messenger.conversations.unarchive');
    Route::patch('/messenger/conversations/{conversation}/assignee', [MessengerController::class, 'reassign'])->name('messenger.reassign');
    Route::patch('/messenger/conversations/{conversation}/receipt', [MessengerController::class, 'updateReceiptPreference'])->name('messenger.receipt');
    Route::post('/messenger/mark-all-read', [MessengerController::class, 'markAllRead'])->name('messenger.mark-all-read');
    Route::patch('/messenger/conversations/{conversation}/deal-stage', [MessengerController::class, 'updateDealStage'])->name('messenger.update-deal-stage');
    Route::patch('/messenger/conversations/{conversation}/deal-pipeline', [MessengerController::class, 'updateDealPipeline'])->name('messenger.update-deal-pipeline');
    Route::post('/messenger/conversations/{conversation}/quick-replies/{quickReply}', [MessengerController::class, 'sendQuickReply'])->name('messenger.send-quick-reply');
    Route::post('/messenger/conversations/{conversation}/tasks', [MessengerTaskController::class, 'store'])
        ->name('messenger.conversations.tasks.store');
    Route::post('/messenger/messages/{message}/quick-reply', [MessengerQuickReplyController::class, 'storeFromMessage'])
        ->name('messenger.messages.quick-reply');
    Route::get('/messenger/messages/{message}/attachments/{index}', [MessengerController::class, 'attachment'])
        ->whereNumber('index')
        ->name('messenger.attachment');

    Route::get('/tasks', [MessengerTaskController::class, 'index'])->name('tasks.index');
    Route::post('/tasks/{task}/complete', [MessengerTaskController::class, 'complete'])->name('tasks.complete');
    Route::post('/tasks/{task}/reopen', [MessengerTaskController::class, 'reopen'])->name('tasks.reopen');
    Route::delete('/tasks/{task}', [MessengerTaskController::class, 'destroy'])->name('tasks.destroy');

    Route::get('/funnels', [FunnelController::class, 'index'])->name('funnels.index');
    Route::post('/pipelines', [PipelineController::class, 'store'])->name('pipelines.store');
    Route::patch('/pipelines/{pipeline}', [PipelineController::class, 'update'])->name('pipelines.update');
    Route::post('/pipelines/{pipeline}/default', [PipelineController::class, 'setDefault'])->name('pipelines.default');
    Route::delete('/pipelines/{pipeline}', [PipelineController::class, 'destroy'])->name('pipelines.destroy');
    Route::post('/pipelines/{pipeline}/stages', [StageController::class, 'store'])->name('stages.store');
    Route::patch('/pipelines/{pipeline}/stages/reorder', [StageController::class, 'reorder'])->name('stages.reorder');
    Route::patch('/stages/{stage}', [StageController::class, 'update'])->name('stages.update');
    Route::delete('/stages/{stage}', [StageController::class, 'destroy'])->name('stages.destroy');
    Route::post('/stage-tunnels', [StageTunnelController::class, 'store'])->name('stage-tunnels.store');
    Route::delete('/stage-tunnels/{stage_tunnel}', [StageTunnelController::class, 'destroy'])->name('stage-tunnels.destroy');
    Route::post('/pipeline-tunnels', [PipelineTunnelController::class, 'store'])->name('pipeline-tunnels.store');
    Route::delete('/pipeline-tunnels/{pipeline_tunnel}', [PipelineTunnelController::class, 'destroy'])->name('pipeline-tunnels.destroy');
    Route::get('/broadcasts', [BroadcastController::class, 'index'])->name('broadcasts.index');
    Route::post('/broadcasts', [BroadcastController::class, 'store'])->name('broadcasts.store');
    Route::post('/broadcasts/preview', [BroadcastController::class, 'preview'])->name('broadcasts.preview');
    Route::get('/broadcasts/{broadcastCampaign}', [BroadcastController::class, 'show'])->name('broadcasts.show');
    Route::post('/broadcasts/{broadcastCampaign}/cancel', [BroadcastController::class, 'cancel'])->name('broadcasts.cancel');

    Route::get('/shop-sales', [ShopSaleController::class, 'index'])->name('shop-sales.index');
    Route::get('/shop-sales/report', [ShopSaleController::class, 'report'])->name('shop-sales.report');
    Route::get('/shop-sales/catalog', [ShopSaleController::class, 'catalog'])->name('shop-sales.catalog');
    Route::post('/shop-sales/conversations/{conversation}', [ShopSaleController::class, 'store'])->name('shop-sales.store');
    Route::post('/shop-sales/conversations/{conversation}/manual', [ShopSaleController::class, 'storeManual'])->name('shop-sales.store-manual');
    Route::post('/shop-sales/conversations/{conversation}/quote', [ShopSaleController::class, 'quote'])->name('shop-sales.quote');
    Route::get('/shop-sales/conversations/{conversation}/draft', [ShopSaleController::class, 'showDraft'])->name('shop-sales.draft.show');
    Route::put('/shop-sales/conversations/{conversation}/draft', [ShopSaleController::class, 'saveDraft'])->name('shop-sales.draft.save');
    Route::delete('/shop-sales/conversations/{conversation}/draft', [ShopSaleController::class, 'destroyDraft'])->name('shop-sales.draft.destroy');
    Route::put('/shop-sales/{shopSale}', [ShopSaleController::class, 'update'])->name('shop-sales.update');
    Route::delete('/shop-sales/{shopSale}', [ShopSaleController::class, 'destroy'])->name('shop-sales.destroy');

    Route::get('/integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::get('/integrations/instagram/oauth', [MetaOAuthController::class, 'redirect'])->defaults('provider', 'instagram')->name('integrations.instagram.oauth');
    Route::get('/integrations/instagram/oauth/callback', [MetaOAuthController::class, 'callback'])->defaults('provider', 'instagram')->name('integrations.instagram.callback');
    Route::get('/integrations/facebook/oauth', [MetaOAuthController::class, 'redirect'])->defaults('provider', 'facebook')->name('integrations.facebook.oauth');
    Route::get('/integrations/facebook/oauth/callback', [MetaOAuthController::class, 'callback'])->defaults('provider', 'facebook')->name('integrations.facebook.callback');
    Route::get('/integrations/google/oauth', [GoogleOAuthController::class, 'redirect'])->name('integrations.google.oauth');
    Route::get('/integrations/google/oauth/callback', [GoogleOAuthController::class, 'callback'])->name('integrations.google.callback');
    Route::get('/integrations/meta/oauth/{provider}/select-page', [MetaOAuthController::class, 'selectPage'])->name('integrations.meta.oauth.select-page');
    Route::post('/integrations/meta/oauth/{provider}/select-page', [MetaOAuthController::class, 'storeSelectedPage'])->name('integrations.meta.oauth.select-page.store');
    Route::post('/integrations/whatsapp/connect', [IntegrationController::class, 'connectWhatsapp'])->name('integrations.whatsapp.connect');
    Route::post('/integrations/whatsapp/embedded-signup', [IntegrationController::class, 'completeWhatsappEmbeddedSignup'])->name('integrations.whatsapp.embedded-signup');
    Route::get('/integrations/whatsapp/templates', [IntegrationController::class, 'whatsappTemplates'])->name('integrations.whatsapp.templates');
    Route::post('/integrations/whatsapp/templates', [IntegrationController::class, 'storeWhatsappTemplate'])->name('integrations.whatsapp.templates.store');
    Route::put('/integrations/whatsapp-routing', [IntegrationController::class, 'updateWhatsappRouting'])->name('integrations.whatsapp-routing');
    Route::put('/integrations/{provider}', [IntegrationController::class, 'update'])->name('integrations.update');
    Route::delete('/integrations/{provider}', [IntegrationController::class, 'destroy'])->name('integrations.destroy');
    Route::get('/tariffs', [TariffController::class, 'index'])->name('tariffs.index');

    Route::get('/positions', [PositionController::class, 'index'])->name('positions.index');
    Route::post('/positions', [PositionController::class, 'store'])->name('positions.store');
    Route::put('/positions/{position}', [PositionController::class, 'update'])->name('positions.update');
    Route::delete('/positions/{position}', [PositionController::class, 'destroy'])->name('positions.destroy');

    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
    Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
    Route::post('/employees/import', [EmployeeController::class, 'import'])->name('employees.import');
    Route::get('/employees/sample', [EmployeeController::class, 'sample'])->name('employees.sample');
    Route::put('/employees/{employee}', [EmployeeController::class, 'update'])->name('employees.update');
    Route::post('/employees/{employee}/dismiss', [EmployeeController::class, 'dismiss'])->name('employees.dismiss');
    Route::post('/employees/{employee}/restore', [EmployeeController::class, 'restore'])->name('employees.restore');
    Route::delete('/employees/{employee}', [EmployeeController::class, 'destroy'])->name('employees.destroy');

    Route::get('/company-profile', [CompanyProfileController::class, 'index'])->name('company-profile.index');
    Route::put('/company-profile', [CompanyProfileController::class, 'update'])->name('company-profile.update');
    Route::get('/chat-distribution', [ChatDistributionController::class, 'index'])->name('chat-distribution.index');
    Route::get('/proposals', [CommercialProposalController::class, 'index'])->name('proposals.index');
    Route::put('/proposals/profile', [CommercialProposalController::class, 'updateProfile'])->name('proposals.profile');
    Route::post('/proposals', [CommercialProposalController::class, 'store'])->name('proposals.store');
    Route::put('/proposals/{proposal}', [CommercialProposalController::class, 'update'])->name('proposals.update');
    Route::get('/expenses', [CompanyExpenseController::class, 'index'])->name('expenses.index');
    Route::post('/expenses', [CompanyExpenseController::class, 'store'])->name('expenses.store');
    Route::delete('/expenses/{expense}', [CompanyExpenseController::class, 'destroy'])->name('expenses.destroy');
    Route::put('/chat-distribution', [ChatDistributionController::class, 'update'])->name('chat-distribution.update');

    Route::get('/deals', function (Request $request) {
        return redirect()->route('funnels.index', $request->query());
    })->name('deals.index');
    Route::post('/deals', [DealController::class, 'store'])->name('deals.store');
    Route::patch('/deals/{deal}/stage', [DealController::class, 'updateStage'])->name('deals.update-stage');
    Route::delete('/deals/{deal}', [DealController::class, 'destroy'])->name('deals.destroy');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/logo', [ProfileController::class, 'updateLogo'])->name('profile.logo');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
