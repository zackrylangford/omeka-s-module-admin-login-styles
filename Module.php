<?php
namespace AdminLoginStyles;

use Laminas\EventManager\SharedEventManagerInterface;
use Omeka\Module\AbstractModule;

/**
 * Admin Login Styles — restyle the Omeka S login screen.
 *
 * Omeka S renders its login, forgot-password and create-password pages through
 * a stripped-down layout that no site theme touches. That is sensible — those
 * pages exist before a site is chosen — but it means the first screen anyone
 * sees is the only one that cannot be branded.
 *
 * This module attaches a stylesheet to those pages and nothing else. It adds no
 * routes, no controllers and no database tables.
 */
class Module extends AbstractModule
{
    public function attachListeners(SharedEventManagerInterface $sharedEventManager)
    {
        // One identifier covers all four pages. Omeka's `view.layout` event is
        // triggered from the layout view script, and its identifier is the
        // *routed controller* rather than the class doing the rendering (see
        // Omeka\View\Helper\Trigger). All of login, logout, forgot-password and
        // create-password route to Omeka\Controller\Login, so attaching here
        // reaches every page this module styles -- and nothing else.
        $sharedEventManager->attach(
            'Omeka\Controller\Login',
            'view.layout',
            [$this, 'addLoginStyles']
        );
    }

    public function addLoginStyles($event)
    {
        $view = $event->getTarget();
        $view->headLink()->appendStylesheet($view->assetUrl('css/login.css', 'AdminLoginStyles'));
    }
}
