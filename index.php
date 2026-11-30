<?php
/**
 * Front controller for the public website (MVC).
 *   /                -> SiteController::home
 *   /course/12-name  -> SiteController::course   (rewritten by .htaccess to index.php?r=course&id=12)
 *   /history         -> SiteController::history
 *   /sitemap.xml     -> SiteController::sitemap
 *   /robots.txt      -> SiteController::robots
 * Staff pages live in /app/*.php — each one calls its controller.
 */
require_once __DIR__ . '/inc/bootstrap.php';

use App\Controllers\SiteController;
use App\Core\Router;

$router = (new Router())
    ->add('', SiteController::class, 'home')
    ->add('home', SiteController::class, 'home')
    ->add('course', SiteController::class, 'course')
    ->add('history', SiteController::class, 'history')
    ->add('page', SiteController::class, 'customPage')
    ->add('sitemap', SiteController::class, 'sitemap')
    ->add('robots', SiteController::class, 'robots')
    ->add('404', SiteController::class, 'notFound');

$route = $_GET['r'] ?? '';
$router->dispatch(is_string($route) ? $route : '404');
