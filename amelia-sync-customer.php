<?php
/**
 * Plugin Name: Amelia Customer Sync
 * Description: Sync WP users with Amelia customers on registration and role assignment.
 * Version: 1.1.0
 * Author: G. Marnelakis for AV-Digital
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * // Optional: If your WP supports it, declare dependency to load after Amelia:
 * // Requires Plugins: ameliabooking
 */

if (!defined('ABSPATH')) exit;

add_action('plugins_loaded', function () {
    if (!defined('AMELIA_PATH')) {
        return;
    }

    add_action('user_register', 'amelia_mu_sync_customer_from_wp_user', 10, 1);
    add_action('set_user_role', function ($userId, $role, $oldRoles) {
        if ($role === 'wpamelia-customer' || $role === 'amelia-customer') {
            amelia_mu_sync_customer_from_wp_user($userId);
        }
    }, 10, 3);
});

/**
 * Create or link Amelia customer for a given WP user if they have Amelia Customer role.
 */
function amelia_mu_sync_customer_from_wp_user($userId) {
    $wpUser = get_user_by('id', $userId);
    if (!$wpUser || empty($wpUser->ID)) {
        return;
    }

    // Accept both slugs for compatibility
    $roles = (array) ($wpUser->roles ?? []);
    $isAmeliaCustomer = in_array('wpamelia-customer', $roles, true) || in_array('amelia-customer', $roles, true);
    if (!$isAmeliaCustomer) {
        return;
    }

    // Access Amelia container and repositories
    $container = require AMELIA_PATH . '/src/Infrastructure/ContainerConfig/container.php';

    /** @var \AmeliaBooking\Infrastructure\Repository\User\UserRepository $userRepository */
    $userRepository = $container->get('domain.users.repository');

    // If already linked by externalId, done
    try {
        $linked = $userRepository->findByExternalId($wpUser->ID);
        if ($linked instanceof \AmeliaBooking\Domain\Entity\User\AbstractUser) {
            return;
        }
    } catch (\Exception $e) {}

    $email = $wpUser->get('user_email') ?: 'guest@example.com';

    // Try link by email if a customer exists
    try {
        $existingByEmail = $userRepository->getByEmail($email, false, false);
    } catch (\Exception $e) {
        $existingByEmail = null;
    }

    if ($existingByEmail instanceof \AmeliaBooking\Domain\Entity\User\AbstractUser) {
        try {
            $userRepository->updateByEntityId($existingByEmail->getId()->getValue(), $wpUser->ID, 'externalId');
            return;
        } catch (\Exception $e) {}
    }

    // Create new Amelia customer
    $firstName = $wpUser->get('first_name') !== '' ? $wpUser->get('first_name') : $wpUser->get('user_nicename');
    $lastName  = $wpUser->get('last_name') !== '' ? $wpUser->get('last_name') : $wpUser->get('user_nicename');

    $newUser = \AmeliaBooking\Domain\Factory\User\UserFactory::create([
        'type'       => 'customer',
        'firstName'  => $firstName,
        'lastName'   => $lastName,
        'email'      => $email,
        'externalId' => $wpUser->ID,
    ]);

    try {
        $userRepository->add($newUser);
    } catch (\Exception $e) {}
}