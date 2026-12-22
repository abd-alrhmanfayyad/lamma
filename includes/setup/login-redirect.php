<?php

// Keep only the parameters needed to resume this page after sign-in.
function accountAuthQuery(array $query): array
{
    $next = $query['next'] ?? '';
    if (!in_array($next, ['host', 'host-dashboard', 'host-properties', 'host-reservations', 'host-calendar', 'host-cancellation', 'host-payment-adjustment',
        'host-earnings', 'booking', 'reservations', 'payment', 'favorite', 'favorites', 'notifications'], true)) {
        return [];
    }
    $keys = match ($next) {
        'favorite' => ['intent'],
        'reservations' => ['filter', 'page'],
        'payment' => ['reservation'],
        'host-properties' => ['status'],
        'host-reservations' => ['property', 'filter', 'page', 'reservation'],
        'host-calendar' => ['property', 'type', 'month', 'day', 'open'],
        'host-cancellation' => ['reservation', 'day'],
        'host-payment-adjustment' => ['reservation', 'type', 'payment'],
        'host-earnings' => ['property', 'period', 'month', 'page'],
        default => [],
    };
    return ['next' => $next] + array_filter(array_intersect_key($query, array_flip($keys)), 'is_string');
}

// Match the sign-in link to the pending favorite saved in this session.
function activeFavoriteIntent(array $query): ?array
{
    $intent = $_SESSION['favorite_intent'] ?? null;
    if (($query['next'] ?? '') !== 'favorite' || $intent === null || $intent['expires_at'] < time()) {
        return null;
    }
    return hash_equals($intent['token'], $query['intent'] ?? '') ? $intent : null;
}

// Resolve a known page name here so the form never supplies a redirect URL.
function authDestination(array $query, string $locale): string
{
    $next = $query['next'] ?? '';
    if ($next === 'favorite') {
        $intent = activeFavoriteIntent($query);
        return $intent === null ? 'index.php?lang=' . $locale
            : preg_replace('/([?&]lang=)(ar|en)(?=[&#]|$)/', '${1}' . $locale, $intent['return'], 1);
    }
    if ($next === 'favorites') {
        return 'my-favorites.php?lang=' . $locale;
    }
    if ($next === 'notifications') {
        return 'notifications.php?lang=' . $locale;
    }
    if (in_array($next, ['reservations', 'payment'], true)) {
        unset($query['next']);
        $path = $next === 'reservations' ? 'my-reservations.php' : 'payment.php';
        return $path . '?' . http_build_query($query + ['lang' => $locale]);
    }
    if ($next === 'host') {
        return 'host/add-property.php';
    }
    $hostPath = match ($next) {
        'host-dashboard' => 'host/dashboard.php',
        'host-properties' => 'host/my-properties.php',
        'host-reservations' => 'host/reservations.php',
        'host-calendar' => 'host/calendar.php',
        'host-cancellation' => 'host/cancellation.php',
        'host-payment-adjustment' => 'host/payment-adjustment.php',
        'host-earnings' => 'host/earnings.php',
        default => null,
    };
    if ($hostPath !== null) {
        unset($query['next']);
        return $hostPath . '?' . http_build_query($query + ['lang' => $locale]);
    }
    if ($next === 'booking' && isset($_SESSION['booking_draft'])) {
        return 'property.php?' . http_build_query($_SESSION['booking_draft']['filters']) . '#booking';
    }
    return 'index.php';
}
