<?php

declare(strict_types=1);

use DivingOS\Controllers\Api\AuthApiController;
use DivingOS\Controllers\Api\BucketListApiController;
use DivingOS\Controllers\Api\CertificationApiController;
use DivingOS\Controllers\Api\DiveApiController;
use DivingOS\Controllers\Api\DiveSiteApiController;
use DivingOS\Controllers\Api\EquipmentApiController;
use DivingOS\Controllers\Api\GoalApiController;
use DivingOS\Controllers\Api\MaintenanceApiController;
use DivingOS\Controllers\Api\MapApiController;
use DivingOS\Controllers\Api\JournalApiController;
use DivingOS\Controllers\Api\MediaApiController;
use DivingOS\Controllers\Api\MeController;
use DivingOS\Controllers\Api\SearchController;
use DivingOS\Controllers\Api\SpeciesApiController;
use DivingOS\Controllers\Api\StatisticsApiController;
use DivingOS\Controllers\Api\TripApiController;
use DivingOS\Core\Http\Middleware\RequireAuth;
use DivingOS\Core\Http\Middleware\RequireModule;
use DivingOS\Core\Http\Router;

/**
 * Versioned JSON API (brief §21). Same services as the web controllers —
 * this is what the future Android client (and today's JS fetch() calls)
 * talk to.
 */
return function (Router $router): void {
    $router->post('/api/v1/auth/login', [AuthApiController::class, 'login']);
    $router->get('/api/v1/me', [MeController::class, 'show'], [RequireAuth::class]);
    $router->get('/api/v1/search', [SearchController::class, 'search'], [RequireAuth::class]);

    $diveModule = [[RequireModule::class, 'dive.logging']];
    $router->get('/api/v1/dives', [DiveApiController::class, 'index'], $diveModule);
    $router->post('/api/v1/dives', [DiveApiController::class, 'store'], $diveModule);
    $router->get('/api/v1/dives/{id}', [DiveApiController::class, 'show'], $diveModule);
    $router->put('/api/v1/dives/{id}', [DiveApiController::class, 'update'], $diveModule);
    $router->delete('/api/v1/dives/{id}', [DiveApiController::class, 'destroy'], $diveModule);

    $siteModule = [[RequireModule::class, 'dive.sites']];
    $router->get('/api/v1/dive-sites', [DiveSiteApiController::class, 'index'], $siteModule);
    $router->post('/api/v1/dive-sites', [DiveSiteApiController::class, 'store'], $siteModule);
    $router->get('/api/v1/dive-sites/{id}', [DiveSiteApiController::class, 'show'], $siteModule);
    $router->put('/api/v1/dive-sites/{id}', [DiveSiteApiController::class, 'update'], $siteModule);
    $router->post('/api/v1/dive-sites/{id}/favourite', [DiveSiteApiController::class, 'favourite'], $siteModule);
    $router->delete('/api/v1/dive-sites/{id}', [DiveSiteApiController::class, 'destroy'], $siteModule);

    $router->get('/api/v1/maps/sites', [MapApiController::class, 'sites'], [[RequireModule::class, 'maps']]);

    $mediaModule = [[RequireModule::class, 'media.storage']];
    $router->get('/api/v1/media', [MediaApiController::class, 'index'], $mediaModule);
    $router->post('/api/v1/media', [MediaApiController::class, 'store'], $mediaModule);
    $router->get('/api/v1/media/{id}', [MediaApiController::class, 'show'], $mediaModule);
    $router->delete('/api/v1/media/{id}', [MediaApiController::class, 'destroy'], $mediaModule);

    $equipmentModule = [[RequireModule::class, 'equipment.inventory']];
    $router->get('/api/v1/equipment', [EquipmentApiController::class, 'index'], $equipmentModule);
    $router->post('/api/v1/equipment', [EquipmentApiController::class, 'store'], $equipmentModule);
    $router->get('/api/v1/equipment/{id}', [EquipmentApiController::class, 'show'], $equipmentModule);
    $router->put('/api/v1/equipment/{id}', [EquipmentApiController::class, 'update'], $equipmentModule);
    $router->delete('/api/v1/equipment/{id}', [EquipmentApiController::class, 'destroy'], $equipmentModule);
    $router->get('/api/v1/equipment/{id}/maintenance', [MaintenanceApiController::class, 'index'], $equipmentModule);
    $router->post('/api/v1/equipment/{id}/maintenance', [MaintenanceApiController::class, 'store'], $equipmentModule);
    $router->delete('/api/v1/equipment/{id}/maintenance/{maintenanceId}', [MaintenanceApiController::class, 'destroy'], $equipmentModule);

    $tripModule = [[RequireModule::class, 'trip.planning']];
    $router->get('/api/v1/trips', [TripApiController::class, 'index'], $tripModule);
    $router->post('/api/v1/trips', [TripApiController::class, 'store'], $tripModule);
    $router->get('/api/v1/trips/{id}', [TripApiController::class, 'show'], $tripModule);
    $router->put('/api/v1/trips/{id}', [TripApiController::class, 'update'], $tripModule);
    $router->delete('/api/v1/trips/{id}', [TripApiController::class, 'destroy'], $tripModule);
    $router->get('/api/v1/trips/{id}/costs', [TripApiController::class, 'listCosts'], $tripModule);
    $router->post('/api/v1/trips/{id}/costs', [TripApiController::class, 'addCost'], $tripModule);
    $router->delete('/api/v1/trips/{id}/costs/{costId}', [TripApiController::class, 'deleteCost'], $tripModule);
    $router->get('/api/v1/trips/{id}/packing', [TripApiController::class, 'listPacking'], $tripModule);
    $router->post('/api/v1/trips/{id}/packing', [TripApiController::class, 'addPacking'], $tripModule);
    $router->post('/api/v1/trips/{id}/packing/{itemId}/toggle', [TripApiController::class, 'togglePacking'], $tripModule);
    $router->delete('/api/v1/trips/{id}/packing/{itemId}', [TripApiController::class, 'deletePacking'], $tripModule);

    $speciesModule = [[RequireModule::class, 'species.tracking']];
    $router->get('/api/v1/species', [SpeciesApiController::class, 'index'], $speciesModule);
    $router->post('/api/v1/species', [SpeciesApiController::class, 'store'], $speciesModule);
    $router->get('/api/v1/species/stats', [SpeciesApiController::class, 'stats'], $speciesModule);
    $router->get('/api/v1/species/goals', [SpeciesApiController::class, 'listGoals'], $speciesModule);
    $router->post('/api/v1/species/goals', [SpeciesApiController::class, 'storeGoal'], $speciesModule);
    $router->delete('/api/v1/species/goals/{id}', [SpeciesApiController::class, 'deleteGoal'], $speciesModule);
    $router->get('/api/v1/species/{id}', [SpeciesApiController::class, 'show'], $speciesModule);
    $router->put('/api/v1/species/{id}', [SpeciesApiController::class, 'update'], $speciesModule);
    $router->delete('/api/v1/species/{id}', [SpeciesApiController::class, 'destroy'], $speciesModule);
    $router->post('/api/v1/species/{id}/wanted/toggle', [SpeciesApiController::class, 'toggleWanted'], $speciesModule);
    $router->get('/api/v1/species/{id}/encounters', [SpeciesApiController::class, 'listEncounters'], $speciesModule);
    $router->post('/api/v1/species/{id}/encounters', [SpeciesApiController::class, 'addEncounter'], $speciesModule);
    $router->delete('/api/v1/species/{id}/encounters/{encounterId}', [SpeciesApiController::class, 'deleteEncounter'], $speciesModule);

    $journalModule = [[RequireModule::class, 'journal']];
    $router->get('/api/v1/journal', [JournalApiController::class, 'index'], $journalModule);
    $router->post('/api/v1/journal', [JournalApiController::class, 'store'], $journalModule);
    $router->get('/api/v1/journal/{id}', [JournalApiController::class, 'show'], $journalModule);
    $router->put('/api/v1/journal/{id}', [JournalApiController::class, 'update'], $journalModule);
    $router->delete('/api/v1/journal/{id}', [JournalApiController::class, 'destroy'], $journalModule);

    $certModule = [[RequireModule::class, 'certifications']];
    $router->get('/api/v1/certifications', [CertificationApiController::class, 'index'], $certModule);
    $router->post('/api/v1/certifications', [CertificationApiController::class, 'store'], $certModule);
    $router->get('/api/v1/certifications/{id}', [CertificationApiController::class, 'show'], $certModule);
    $router->put('/api/v1/certifications/{id}', [CertificationApiController::class, 'update'], $certModule);
    $router->delete('/api/v1/certifications/{id}', [CertificationApiController::class, 'destroy'], $certModule);

    $goalModule = [[RequireModule::class, 'goals']];
    $router->get('/api/v1/goals', [GoalApiController::class, 'index'], $goalModule);
    $router->post('/api/v1/goals', [GoalApiController::class, 'store'], $goalModule);
    $router->get('/api/v1/goals/{id}', [GoalApiController::class, 'show'], $goalModule);
    $router->post('/api/v1/goals/{id}/abandon', [GoalApiController::class, 'abandon'], $goalModule);
    $router->delete('/api/v1/goals/{id}', [GoalApiController::class, 'destroy'], $goalModule);

    $bucketModule = [[RequireModule::class, 'bucket.list']];
    $router->get('/api/v1/bucket-list', [BucketListApiController::class, 'index'], $bucketModule);
    $router->post('/api/v1/bucket-list', [BucketListApiController::class, 'store'], $bucketModule);
    $router->get('/api/v1/bucket-list/{id}', [BucketListApiController::class, 'show'], $bucketModule);
    $router->put('/api/v1/bucket-list/{id}', [BucketListApiController::class, 'update'], $bucketModule);
    $router->post('/api/v1/bucket-list/{id}/done', [BucketListApiController::class, 'markDone'], $bucketModule);
    $router->delete('/api/v1/bucket-list/{id}', [BucketListApiController::class, 'destroy'], $bucketModule);

    $router->get('/api/v1/statistics', [StatisticsApiController::class, 'index'], [[RequireModule::class, 'statistics']]);
};
