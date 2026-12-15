<?php

declare(strict_types=1);

use DivingOS\Admin\AdminController;
use DivingOS\Admin\SpeciesReviewController;
use DivingOS\Controllers\Web\AppImportController;
use DivingOS\Controllers\Web\AuthController;
use DivingOS\Controllers\Web\BucketListController;
use DivingOS\Controllers\Web\CertificationController;
use DivingOS\Controllers\Web\DiveController;
use DivingOS\Controllers\Web\DiveImportController;
use DivingOS\Controllers\Web\DiveSiteController;
use DivingOS\Controllers\Web\DiveSiteImportController;
use DivingOS\Controllers\Web\EquipmentController;
use DivingOS\Controllers\Web\FeedController;
use DivingOS\Controllers\Web\FriendController;
use DivingOS\Controllers\Web\GoalController;
use DivingOS\Controllers\Web\HomeController;
use DivingOS\Controllers\Web\JournalController;
use DivingOS\Controllers\Web\MaintenanceController;
use DivingOS\Controllers\Web\MapController;
use DivingOS\Controllers\Web\MediaController;
use DivingOS\Controllers\Web\ProfileController;
use DivingOS\Controllers\Web\SpeciesController;
use DivingOS\Controllers\Web\SpeciesImportController;
use DivingOS\Controllers\Web\StatisticsController;
use DivingOS\Controllers\Web\TripAlbumController;
use DivingOS\Controllers\Web\TripController;
use DivingOS\Controllers\Web\TripImportController;
use DivingOS\Core\Http\Middleware\RequireAuth;
use DivingOS\Core\Http\Middleware\RequireModule;
use DivingOS\Core\Http\Middleware\RequirePlatformAdmin;
use DivingOS\Core\Http\Router;

return function (Router $router): void {
    $router->get('/', [HomeController::class, 'index']);
    $router->get('/dashboard', [HomeController::class, 'dashboard'], [RequireAuth::class]);

    $router->get('/register', [AuthController::class, 'showRegister']);
    $router->post('/register', [AuthController::class, 'register']);
    $router->get('/login', [AuthController::class, 'showLogin']);
    $router->post('/login', [AuthController::class, 'login']);
    $router->post('/logout', [AuthController::class, 'logout'], [RequireAuth::class]);
    $router->get('/forgot-password', [AuthController::class, 'showForgotPassword']);
    $router->post('/forgot-password', [AuthController::class, 'forgotPassword']);
    $router->get('/reset-password', [AuthController::class, 'showResetPassword']);
    $router->post('/reset-password', [AuthController::class, 'resetPassword']);
    $router->get('/verify-email', [AuthController::class, 'verifyEmail']);
    $router->post('/resend-verification', [AuthController::class, 'resendVerification']);

    $router->get('/profile', [ProfileController::class, 'show'], [RequireAuth::class]);
    $router->post('/profile', [ProfileController::class, 'update'], [RequireAuth::class]);

    $diveModule = [[RequireModule::class, 'dive.logging']];
    $router->get('/dives', [DiveController::class, 'index'], $diveModule);
    $router->get('/dives/create', [DiveController::class, 'create'], $diveModule);
    $router->post('/dives', [DiveController::class, 'store'], $diveModule);
    // Static /dives/import* routes must be registered before the /dives/{id}
    // variable route below — fast-route rejects a static route declared
    // after a variable route already occupies that position, rather than
    // silently preferring it.
    $router->get('/dives/import', [DiveImportController::class, 'show'], $diveModule);
    $router->post('/dives/import', [DiveImportController::class, 'upload'], $diveModule);
    $router->get('/dives/import/{id}', [DiveImportController::class, 'preview'], $diveModule);
    $router->post('/dives/import/{id}/commit', [DiveImportController::class, 'commit'], $diveModule);
    $router->post('/dives/import/{id}/cancel', [DiveImportController::class, 'cancel'], $diveModule);
    $router->get('/dives/{id}', [DiveController::class, 'show'], $diveModule);
    $router->get('/dives/{id}/edit', [DiveController::class, 'edit'], $diveModule);
    $router->post('/dives/{id}', [DiveController::class, 'update'], $diveModule);
    $router->post('/dives/{id}/delete', [DiveController::class, 'destroy'], $diveModule);
    $router->post('/dives/{id}/signature', [DiveController::class, 'saveSignature'], $diveModule);
    $router->post('/dives/{id}/signature/{role}/delete', [DiveController::class, 'deleteSignature'], $diveModule);

    // The phone app's export file (dives, sites, trips, species, gear, progress).
    $router->get('/app-import', [AppImportController::class, 'show'], $diveModule);
    $router->post('/app-import', [AppImportController::class, 'upload'], $diveModule);
    $router->post('/app-import/export', [AppImportController::class, 'export'], $diveModule);
    $router->get('/app-import/{token}', [AppImportController::class, 'preview'], $diveModule);
    $router->post('/app-import/{token}/commit', [AppImportController::class, 'commit'], $diveModule);
    $router->post('/app-import/{token}/cancel', [AppImportController::class, 'cancel'], $diveModule);

    $siteModule = [[RequireModule::class, 'dive.sites']];
    $router->get('/dive-sites', [DiveSiteController::class, 'index'], $siteModule);
    $router->get('/dive-sites/create', [DiveSiteController::class, 'create'], $siteModule);
    $router->get('/dive-sites/import', [DiveSiteImportController::class, 'show'], $siteModule);
    $router->post('/dive-sites/import', [DiveSiteImportController::class, 'upload'], $siteModule);
    $router->get('/dive-sites/import/template.csv', [DiveSiteImportController::class, 'template'], $siteModule);
    $router->get('/dive-sites/import/{token}', [DiveSiteImportController::class, 'preview'], $siteModule);
    $router->post('/dive-sites/import/{token}/commit', [DiveSiteImportController::class, 'commit'], $siteModule);
    $router->post('/dive-sites/import/{token}/cancel', [DiveSiteImportController::class, 'cancel'], $siteModule);
    $router->post('/dive-sites', [DiveSiteController::class, 'store'], $siteModule);
    $router->get('/dive-sites/{id}', [DiveSiteController::class, 'show'], $siteModule);
    $router->get('/dive-sites/{id}/edit', [DiveSiteController::class, 'edit'], $siteModule);
    $router->post('/dive-sites/{id}', [DiveSiteController::class, 'update'], $siteModule);
    $router->post('/dive-sites/{id}/favourite', [DiveSiteController::class, 'favourite'], $siteModule);
    $router->post('/dive-sites/{id}/species', [DiveSiteController::class, 'addSpecies'], $siteModule);
    $router->post('/dive-sites/{id}/species/{linkId}/delete', [DiveSiteController::class, 'removeSpecies'], $siteModule);
    $router->post('/dive-sites/{id}/delete', [DiveSiteController::class, 'destroy'], $siteModule);

    $router->get('/maps', [MapController::class, 'index'], [[RequireModule::class, 'maps']]);

    $mediaModule = [[RequireModule::class, 'media.storage']];
    $router->get('/media', [MediaController::class, 'index'], $mediaModule);
    $router->post('/media', [MediaController::class, 'store'], $mediaModule);
    // Files/thumbs stay reachable when Media is off: other modules (dives, trips, species) show photos through them.
    $router->get('/media/{id}/file', [MediaController::class, 'file'], [RequireAuth::class]);
    $router->get('/media/{id}/thumb', [MediaController::class, 'thumb'], [RequireAuth::class]);
    $router->post('/media/{id}/delete', [MediaController::class, 'destroy'], $mediaModule);

    $equipmentModule = [[RequireModule::class, 'equipment.inventory']];
    $router->get('/maintenance', [MaintenanceController::class, 'index'], [[RequireModule::class, 'equipment.maintenance']]);
    $router->get('/equipment', [EquipmentController::class, 'index'], $equipmentModule);
    $router->get('/equipment/create', [EquipmentController::class, 'create'], $equipmentModule);
    $router->post('/equipment', [EquipmentController::class, 'store'], $equipmentModule);
    $router->get('/equipment/{id}', [EquipmentController::class, 'show'], $equipmentModule);
    $router->get('/equipment/{id}/edit', [EquipmentController::class, 'edit'], $equipmentModule);
    $router->post('/equipment/{id}', [EquipmentController::class, 'update'], $equipmentModule);
    $router->post('/equipment/{id}/delete', [EquipmentController::class, 'destroy'], $equipmentModule);
    $router->post('/equipment/{id}/maintenance', [MaintenanceController::class, 'store'], $equipmentModule);
    $router->post('/equipment/{id}/maintenance/{maintenanceId}/delete', [MaintenanceController::class, 'destroy'], $equipmentModule);

    $tripModule = [[RequireModule::class, 'trip.planning']];
    $router->get('/trips', [TripController::class, 'index'], $tripModule);
    $router->get('/trips/create', [TripController::class, 'create'], $tripModule);
    $router->get('/trips/import', [TripImportController::class, 'show'], $tripModule);
    $router->post('/trips/import', [TripImportController::class, 'upload'], $tripModule);
    $router->get('/trips/import/template.md', [TripImportController::class, 'template'], $tripModule);
    $router->get('/trips/import/{token}', [TripImportController::class, 'preview'], $tripModule);
    $router->post('/trips/import/{token}/commit', [TripImportController::class, 'commit'], $tripModule);
    $router->post('/trips/import/{token}/cancel', [TripImportController::class, 'cancel'], $tripModule);
    $router->post('/trips', [TripController::class, 'store'], $tripModule);
    $router->get('/trips/{id}', [TripController::class, 'show'], $tripModule);
    $router->get('/trips/{id}/album', [TripAlbumController::class, 'show'], $tripModule);
    $router->get('/trips/{id}/edit', [TripController::class, 'edit'], $tripModule);
    $router->post('/trips/{id}', [TripController::class, 'update'], $tripModule);
    $router->post('/trips/{id}/delete', [TripController::class, 'destroy'], $tripModule);
    $router->post('/trips/{id}/costs', [TripController::class, 'addCost'], $tripModule);
    $router->post('/trips/{id}/costs/{costId}/delete', [TripController::class, 'deleteCost'], $tripModule);
    $router->post('/trips/{id}/packing', [TripController::class, 'addPackingItem'], $tripModule);
    $router->post('/trips/{id}/packing/{itemId}/toggle', [TripController::class, 'togglePackingItem'], $tripModule);
    $router->post('/trips/{id}/packing/{itemId}/delete', [TripController::class, 'deletePackingItem'], $tripModule);
    $router->post('/trips/{id}/planning', [TripController::class, 'addPlanningItem'], $tripModule);
    $router->post('/trips/{id}/planning/{itemId}/toggle', [TripController::class, 'togglePlanningItem'], $tripModule);
    $router->post('/trips/{id}/planning/{itemId}/delete', [TripController::class, 'deletePlanningItem'], $tripModule);
    $router->post('/trips/{id}/destinations', [TripController::class, 'addDestinationOption'], $tripModule);
    $router->post('/trips/{id}/destinations/{optionId}/select', [TripController::class, 'selectDestinationOption'], $tripModule);
    $router->post('/trips/{id}/destinations/{optionId}/delete', [TripController::class, 'deleteDestinationOption'], $tripModule);
    $router->post('/trips/{id}/sites', [TripController::class, 'addCandidateSite'], $tripModule);
    $router->post('/trips/{id}/sites/{siteId}/select', [TripController::class, 'selectCandidateSite'], $tripModule);
    $router->post('/trips/{id}/sites/{siteId}/delete', [TripController::class, 'deleteCandidateSite'], $tripModule);
    $router->post('/trips/{id}/accommodation', [TripController::class, 'addAccommodationOption'], $tripModule);
    $router->post('/trips/{id}/accommodation/{optionId}/select', [TripController::class, 'selectAccommodationOption'], $tripModule);
    $router->post('/trips/{id}/accommodation/{optionId}/delete', [TripController::class, 'deleteAccommodationOption'], $tripModule);
    $router->post('/trips/{id}/gear', [TripController::class, 'addGearItem'], $tripModule);
    $router->post('/trips/{id}/gear/{itemId}/status', [TripController::class, 'setGearItemStatus'], $tripModule);
    $router->post('/trips/{id}/gear/{itemId}/delete', [TripController::class, 'deleteGearItem'], $tripModule);
    $router->post('/trips/{id}/budget', [TripController::class, 'setBudgetCategory'], $tripModule);
    $router->post('/trips/{id}/budget/{categoryId}/delete', [TripController::class, 'deleteBudgetCategory'], $tripModule);
    $router->post('/trips/{id}/savings', [TripController::class, 'updateSavings'], $tripModule);

    $speciesModule = [[RequireModule::class, 'species.tracking']];
    $router->get('/species', [SpeciesController::class, 'index'], $speciesModule);
    $router->get('/species/create', [SpeciesController::class, 'create'], $speciesModule);
    $router->get('/species/import', [SpeciesImportController::class, 'show'], $speciesModule);
    $router->post('/species/import', [SpeciesImportController::class, 'upload'], $speciesModule);
    $router->get('/species/import/template.csv', [SpeciesImportController::class, 'template'], $speciesModule);
    $router->get('/species/import/{token}', [SpeciesImportController::class, 'preview'], $speciesModule);
    $router->post('/species/import/{token}/commit', [SpeciesImportController::class, 'commit'], $speciesModule);
    $router->post('/species/import/{token}/cancel', [SpeciesImportController::class, 'cancel'], $speciesModule);
    $router->post('/species', [SpeciesController::class, 'store'], $speciesModule);
    $router->get('/species/stats', [SpeciesController::class, 'stats'], $speciesModule);
    $router->get('/species/goals', [SpeciesController::class, 'goals'], $speciesModule);
    $router->post('/species/goals', [SpeciesController::class, 'storeGoal'], $speciesModule);
    $router->post('/species/goals/{id}/abandon', [SpeciesController::class, 'abandonGoal'], $speciesModule);
    $router->post('/species/goals/{id}/delete', [SpeciesController::class, 'deleteGoal'], $speciesModule);
    $router->get('/species/{id}', [SpeciesController::class, 'show'], $speciesModule);
    $router->get('/species/{id}/edit', [SpeciesController::class, 'edit'], $speciesModule);
    $router->post('/species/{id}', [SpeciesController::class, 'update'], $speciesModule);
    $router->post('/species/{id}/delete', [SpeciesController::class, 'destroy'], $speciesModule);
    $router->post('/species/{id}/wanted/toggle', [SpeciesController::class, 'toggleWanted'], $speciesModule);
    $router->post('/species/{id}/notes', [SpeciesController::class, 'updateNotes'], $speciesModule);
    $router->post('/species/{id}/encounters', [SpeciesController::class, 'addEncounter'], $speciesModule);
    $router->post('/species/{id}/encounters/{encounterId}/delete', [SpeciesController::class, 'deleteEncounter'], $speciesModule);

    $journalModule = [[RequireModule::class, 'journal']];
    $router->get('/journal', [JournalController::class, 'index'], $journalModule);
    $router->get('/journal/create', [JournalController::class, 'create'], $journalModule);
    $router->post('/journal', [JournalController::class, 'store'], $journalModule);
    $router->get('/journal/{id}', [JournalController::class, 'show'], $journalModule);
    $router->get('/journal/{id}/edit', [JournalController::class, 'edit'], $journalModule);
    $router->post('/journal/{id}', [JournalController::class, 'update'], $journalModule);
    $router->post('/journal/{id}/delete', [JournalController::class, 'destroy'], $journalModule);

    // Public share link — deliberately no RequireAuth/RequireModule; see
    // JournalController::share() and JournalService::findByShareToken().
    $router->get('/j/{token}', [JournalController::class, 'share']);

    $certModule = [[RequireModule::class, 'certifications']];
    $router->get('/certifications', [CertificationController::class, 'index'], $certModule);
    $router->get('/certifications/create', [CertificationController::class, 'create'], $certModule);
    $router->post('/certifications', [CertificationController::class, 'store'], $certModule);
    $router->get('/certifications/{id}', [CertificationController::class, 'show'], $certModule);
    $router->get('/certifications/{id}/edit', [CertificationController::class, 'edit'], $certModule);
    $router->post('/certifications/{id}', [CertificationController::class, 'update'], $certModule);
    $router->post('/certifications/{id}/delete', [CertificationController::class, 'destroy'], $certModule);

    $goalModule = [[RequireModule::class, 'goals']];
    $router->get('/goals', [GoalController::class, 'index'], $goalModule);
    $router->post('/goals', [GoalController::class, 'store'], $goalModule);
    $router->post('/goals/{id}/abandon', [GoalController::class, 'abandon'], $goalModule);
    $router->post('/goals/{id}/reactivate', [GoalController::class, 'reactivate'], $goalModule);
    $router->post('/goals/{id}/achieved', [GoalController::class, 'markAchieved'], $goalModule);
    $router->post('/goals/{id}/delete', [GoalController::class, 'destroy'], $goalModule);

    $bucketModule = [[RequireModule::class, 'bucket.list']];
    $router->get('/bucket-list', [BucketListController::class, 'index'], $bucketModule);
    $router->post('/bucket-list', [BucketListController::class, 'store'], $bucketModule);
    $router->get('/bucket-list/{id}/edit', [BucketListController::class, 'edit'], $bucketModule);
    $router->post('/bucket-list/{id}', [BucketListController::class, 'update'], $bucketModule);
    $router->post('/bucket-list/{id}/done', [BucketListController::class, 'markDone'], $bucketModule);
    $router->post('/bucket-list/{id}/planned', [BucketListController::class, 'markPlanned'], $bucketModule);
    $router->post('/bucket-list/{id}/reopen', [BucketListController::class, 'reopen'], $bucketModule);
    $router->post('/bucket-list/{id}/delete', [BucketListController::class, 'destroy'], $bucketModule);

    $router->get('/statistics', [StatisticsController::class, 'index'], [[RequireModule::class, 'statistics']]);

    $friendsModule = [[RequireModule::class, 'social.friends']];
    $router->get('/friends', [FriendController::class, 'index'], $friendsModule);
    $router->post('/friends/request', [FriendController::class, 'request'], $friendsModule);
    $router->post('/friends/{id}/accept', [FriendController::class, 'accept'], $friendsModule);
    $router->post('/friends/{id}/decline', [FriendController::class, 'decline'], $friendsModule);
    $router->post('/friends/{userId}/remove', [FriendController::class, 'remove'], $friendsModule);

    $feedModule = [[RequireModule::class, 'social.feed']];
    $router->get('/feed', [FeedController::class, 'index'], $feedModule);
    $router->post('/feed', [FeedController::class, 'store'], $feedModule);
    $router->post('/feed/share', [FeedController::class, 'share'], $feedModule);
    $router->post('/feed/{id}/like', [FeedController::class, 'like'], $feedModule);
    $router->post('/feed/{id}/comment', [FeedController::class, 'comment'], $feedModule);
    $router->post('/feed/{id}/comments/{commentId}/delete', [FeedController::class, 'deleteComment'], $feedModule);
    $router->post('/feed/{id}/delete', [FeedController::class, 'destroy'], $feedModule);

    $router->get('/admin', [AdminController::class, 'dashboard'], [RequirePlatformAdmin::class]);
    $router->post('/admin/modules/{key}/toggle', [AdminController::class, 'toggleModule'], [RequirePlatformAdmin::class]);
    $router->post('/admin/flags/{key}/toggle', [AdminController::class, 'toggleFlag'], [RequirePlatformAdmin::class]);

    $router->get('/admin/species-review', [SpeciesReviewController::class, 'index'], [RequirePlatformAdmin::class]);
    $router->post('/admin/species-review/{id}/promote', [SpeciesReviewController::class, 'promote'], [RequirePlatformAdmin::class]);
    $router->post('/admin/species-review/{id}/reject', [SpeciesReviewController::class, 'reject'], [RequirePlatformAdmin::class]);
};
