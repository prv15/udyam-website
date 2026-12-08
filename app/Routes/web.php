<?php

declare(strict_types=1);

use App\Controllers\Website\HomeController;
use App\Controllers\Website\AboutController;
use App\Controllers\Website\BlogController;
use App\Controllers\Website\PageController;
use App\Controllers\Website\NewsletterController;
use App\Controllers\Website\ConsultationController;
use App\Controllers\Website\InvoiceController;
use App\Controllers\Website\PayyantraWebhookController;
use App\Controllers\Website\SubscriptionPlansController;
use App\Controllers\Website\DigitalBusinessCardController;
use App\Controllers\Website\TendersController;

$router->get('/', [HomeController::class, 'index']);
$router->get('/home', [HomeController::class, 'index']);

$router->get('/about', [AboutController::class, 'index']);
$router->get('/subscription-plans', [SubscriptionPlansController::class, 'index']);
$router->get('/notice-tender', [TendersController::class, 'index']);
$router->get('/notice-tender/{id}', [TendersController::class, 'show']);
$router->get('/notices-tenders', [TendersController::class, 'index']);
$router->get('/tenders', [TendersController::class, 'index']);

$router->get('/blog/{slug}', [BlogController::class, 'show']);
$router->post('/newsletter/subscribe', [NewsletterController::class, 'store']);
$router->post('/consultation/request', [ConsultationController::class, 'store']);
$router->get('/invoice/{token}', [InvoiceController::class, 'show']);
$router->get('/invoice/{token}/pdf', [InvoiceController::class, 'pdf']);
$router->post('/payments/payyantra/webhook', [PayyantraWebhookController::class, 'handle']);
$router->get('/card/{slug}', [DigitalBusinessCardController::class, 'show']);
$router->get('/card/{slug}/contact.vcf', [DigitalBusinessCardController::class, 'vcard']);
$router->post('/card/{slug}/event', [DigitalBusinessCardController::class, 'event']);

// Keep this route last so specific website routes always take precedence.
$router->get('/{slug}', [PageController::class, 'show']);
