<?php

use App\Http\Controllers\Api\V1\AppSyncController;
use App\Http\Controllers\Api\V1\AuctionController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\MarketplaceController;
use App\Http\Controllers\Api\V1\MatchScoringController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrganiserDeskController;
use App\Http\Controllers\Api\V1\OrganisationController;
use App\Http\Controllers\Api\V1\OverlayController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PublicContentController;
use App\Http\Controllers\Api\V1\TeamController;
use App\Http\Controllers\Api\V1\TournamentController;
use App\Http\Controllers\Api\V1\UploadController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Auth
    Route::post('/auth/register', [AuthController::class, 'register']);
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword']);

    // Public Content & Stats
    Route::get('/app-config', [PublicContentController::class, 'appConfig']);
    Route::get('/sports', [PublicContentController::class, 'sports']);
    Route::get('/lookups', [AppSyncController::class, 'lookups']);
    Route::get('/players', [TeamController::class, 'searchPlayers']);
    Route::get('/players/{id}', [TeamController::class, 'playerProfile']);
    Route::get('/tournaments/{slug}/teams', [TeamController::class, 'index']);
    Route::get('/teams/{id}', [TeamController::class, 'show']);
    Route::get('/users/{id}/stats', [PublicContentController::class, 'userStats']);
    Route::get('/stats', [PublicContentController::class, 'stats']);
    Route::get('/faqs', [PublicContentController::class, 'faqs']);
    Route::post('/inquiries', [PublicContentController::class, 'submitInquiry']);
    Route::get('/play-sessions', [PublicContentController::class, 'playSessions']);
    Route::get('/academies', [PublicContentController::class, 'academies']);
    Route::get('/venues', [PublicContentController::class, 'venues']);
    Route::post('/venues/{id}/book', [PublicContentController::class, 'bookVenue']);
    Route::get('/certificates/{code}', [PublicContentController::class, 'verifyCertificate']);
    Route::get('/certificates/{code}/pdf', [PublicContentController::class, 'certificatePdf']);
    Route::get('/tournaments/{slug}/overlay', [OverlayController::class, 'show']);

    // Organisations
    Route::get('/organisations', [OrganisationController::class, 'index']);
    Route::get('/organisations/{slug}', [OrganisationController::class, 'show']);

    // Tournaments
    Route::get('/tournaments', [TournamentController::class, 'index']);
    Route::get('/tournaments/{slug}', [TournamentController::class, 'show']);
    Route::get('/tournaments/{slug}/standings', [TournamentController::class, 'standings']);
    Route::get('/tournaments/{slug}/winners', [TournamentController::class, 'winners']);
    Route::get('/matches/{id}', [MatchScoringController::class, 'show']);
    Route::get('/matches/{id}/events', [MatchScoringController::class, 'index']);
    Route::get('/matches/{id}/stream', [MatchScoringController::class, 'stream']);
    Route::post('/tournaments/{slug}/register', [TournamentController::class, 'register']);

    // Crew Marketplace
    Route::get('/marketplace/crew', [MarketplaceController::class, 'index']);
    Route::post('/marketplace/join', [MarketplaceController::class, 'join']);

    // Auctions (public read + player registration)
    Route::get('/auctions', [AuctionController::class, 'index']);
    Route::get('/auctions/{slug}', [AuctionController::class, 'show']);
    Route::post('/auctions/{slug}/players/register', [AuctionController::class, 'registerPlayer']);

    // Razorpay Payments & Webhook
    Route::get('/payments/config', [PaymentController::class, 'config']);
    Route::post('/payments/razorpay/order', [PaymentController::class, 'createOrder']);
    Route::post('/payments/razorpay/verify', [PaymentController::class, 'verify']);
    Route::post('/webhooks/razorpay', [PaymentController::class, 'webhook']);

    // Authenticated routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/uploads', [UploadController::class, 'store']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::get('/auth/sessions', [AuthController::class, 'sessions']);
        Route::delete('/auth/sessions/{id}', [AuthController::class, 'revokeSession']);
        Route::patch('/profile', [AuthController::class, 'updateProfile']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);

        // Unified Website <-> Mobile App Instant Sync & Notifications
        Route::get('/sync', [AppSyncController::class, 'sync']);
        Route::get('/sync/stream', [AppSyncController::class, 'stream']);
        Route::post('/devices/register', [AppSyncController::class, 'registerDevice']);
        Route::delete('/devices/{token}', [AppSyncController::class, 'unregisterDevice']);
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::get('/my/certificates', [PublicContentController::class, 'myCertificates']);
        Route::get('/my/crew-bookings', [MarketplaceController::class, 'myBookings']);
        Route::post('/crew-bookings/{id}/accept', [MarketplaceController::class, 'acceptBooking']);
        Route::post('/crew-bookings/{id}/decline', [MarketplaceController::class, 'declineBooking']);

        Route::get('/dashboard', [TournamentController::class, 'myDashboard']);
        Route::get('/my/organisations', [OrganisationController::class, 'myOrganisations']);
        Route::get('/my/communities', [OrganisationController::class, 'myCommunities']);

        Route::post('/organisations', [OrganisationController::class, 'store']);
        Route::patch('/organisations/{slug}', [OrganisationController::class, 'update']);
        Route::post('/organisations/join-code', [OrganisationController::class, 'joinByCode']);
        Route::post('/organisations/{slug}/follow', [OrganisationController::class, 'follow']);
        Route::delete('/organisations/{slug}/leave', [OrganisationController::class, 'leave']);

        Route::get('/organisations/{slug}/members', [OrganisationController::class, 'members']);
        Route::post('/organisations/{slug}/members', [OrganisationController::class, 'addMember']);
        Route::patch('/organisations/{slug}/members/{userId}', [OrganisationController::class, 'updateMemberRole']);
        Route::delete('/organisations/{slug}/members/{userId}', [OrganisationController::class, 'removeMember']);
        Route::post('/organisations/{slug}/invitations', [OrganisationController::class, 'createInvite']);

        Route::post('/tournaments/{slug}/teams', [TeamController::class, 'store']);
        Route::patch('/teams/{id}', [TeamController::class, 'update']);
        Route::delete('/teams/{id}', [TeamController::class, 'destroy']);
        Route::post('/teams/{id}/players', [TeamController::class, 'addPlayer']);
        Route::patch('/teams/{id}/players/{playerId}', [TeamController::class, 'updatePlayer']);
        Route::delete('/teams/{id}/players/{playerId}', [TeamController::class, 'removePlayer']);
        Route::post('/teams/{id}/invites', [TeamController::class, 'createInvite']);
        Route::post('/invites/{code}/accept', [TeamController::class, 'acceptInvite']);

        Route::post('/tournaments', [TournamentController::class, 'store']);
        Route::patch('/tournaments/{slug}', [TournamentController::class, 'update']);
        Route::post('/tournaments/{slug}/toggle-registrations', [TournamentController::class, 'toggleRegistrations']);
        Route::delete('/tournaments/{slug}', [TournamentController::class, 'destroy']);
        Route::post('/tournaments/{slug}/draws', [TournamentController::class, 'generateDraws']);
        Route::patch('/matches/{matchId}/score', [TournamentController::class, 'updateScore']);
        Route::post('/matches/{id}/start', [MatchScoringController::class, 'start']);
        Route::post('/matches/{id}/events', [MatchScoringController::class, 'storeBatch']);
        Route::post('/matches/{id}/events/undo', [MatchScoringController::class, 'undo']);
        Route::post('/matches/{id}/undo', [MatchScoringController::class, 'undo']);
        Route::post('/matches/{id}/finish', [MatchScoringController::class, 'finish']);
        Route::post('/tournaments/{slug}/manage/certificates', [OrganiserDeskController::class, 'issueCertificate']);

        // Organiser Desk (/tournaments/{slug}/manage)
        Route::get('/tournaments/{slug}/manage', [OrganiserDeskController::class, 'overview']);
        Route::post('/tournaments/{slug}/manage/registrations/{regId}', [OrganiserDeskController::class, 'reviewRegistration']);
        Route::patch('/tournaments/{slug}/manage/registrations/{regId}', [OrganiserDeskController::class, 'updateRegistration']);
        Route::patch('/tournaments/{slug}/manage/email-settings', [OrganiserDeskController::class, 'saveEmailSettings']);
        Route::post('/tournaments/{slug}/manage/pass-types', [OrganiserDeskController::class, 'savePassType']);
        Route::post('/tournaments/{slug}/manage/categories', [OrganiserDeskController::class, 'saveCategory']);
        Route::delete('/tournaments/{slug}/manage/categories/{catId}', [OrganiserDeskController::class, 'deleteCategory']);
        Route::post('/tournaments/{slug}/manage/groups', [OrganiserDeskController::class, 'saveGroup']);
        Route::post('/tournaments/{slug}/manage/teams', [OrganiserDeskController::class, 'addTeam']);
        Route::post('/tournaments/{slug}/manage/teams/assign-evenly', [OrganiserDeskController::class, 'assignRemainingEvenly']);
        Route::patch('/tournaments/{slug}/manage/teams/{teamId}', [OrganiserDeskController::class, 'updateTeam']);
        Route::delete('/tournaments/{slug}/manage/teams/{teamId}', [OrganiserDeskController::class, 'deleteTeam']);
        Route::post('/tournaments/{slug}/manage/auction/enable', [OrganiserDeskController::class, 'enableAuction']);
        Route::patch('/tournaments/{slug}/manage/auction/config', [OrganiserDeskController::class, 'updateAuctionConfig']);
        Route::post('/tournaments/{slug}/manage/auction/teams', [OrganiserDeskController::class, 'addAuctionTeam']);
        Route::post('/tournaments/{slug}/manage/auction/players', [OrganiserDeskController::class, 'addAuctionPlayer']);
        Route::post('/tournaments/{slug}/manage/auction/conductors', [OrganiserDeskController::class, 'addConductor']);
        Route::post('/tournaments/{slug}/manage/check-in', [OrganiserDeskController::class, 'checkIn']);
        Route::post('/tournaments/{slug}/manage/draws', [OrganiserDeskController::class, 'generateDraws']);
        Route::patch('/tournaments/{slug}/manage/matches/{matchId}', [OrganiserDeskController::class, 'updateMatch']);
        Route::post('/tournaments/{slug}/manage/schedule', [OrganiserDeskController::class, 'saveSchedule']);
        Route::post('/tournaments/{slug}/manage/courts', [OrganiserDeskController::class, 'saveCourt']);
        Route::patch('/tournaments/{slug}/overlay', [OverlayController::class, 'update']);

        Route::post('/marketplace/crew/{id}/book', [MarketplaceController::class, 'book']);

        // Auctions (organizer, auctioneer, team owner)
        Route::post('/auctions', [AuctionController::class, 'store']);
        Route::post('/auctions/{id}/bid', [AuctionController::class, 'bid']);
        Route::post('/auctions/{id}/next-player', [AuctionController::class, 'nextPlayer']);
        Route::post('/auctions/{id}/sold', [AuctionController::class, 'sold']);
        Route::post('/auctions/{id}/unsold', [AuctionController::class, 'unsold']);
        Route::post('/auctions/{id}/undo', [AuctionController::class, 'undo']);
        Route::post('/auctions/{id}/toggle-pause', [AuctionController::class, 'togglePause']);
        Route::post('/auctions/{id}/import-to-tournament', [AuctionController::class, 'importToTournament']);
    });
});
