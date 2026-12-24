<?php

require_once __DIR__ . '/../../classes/favorites/Favorite.php';

function favoriteReturnUrl(string $page, int $propertyId, array $input, string $locale): string
{
    // Only carry known text filters into the return URL.
    $filters = array_filter(array_intersect_key($input, array_flip(['category', 'city', 'date', 'type', 'guests', 'sort'])), 'is_string');
    $resultsPage = filter_var($input['results_page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($resultsPage) {
        $filters['page'] = $resultsPage;
    }
    if ($page === 'property' && in_array($input['from'] ?? null, ['index', 'favorites'], true)) {
        $filters['from'] = $input['from'];
    }
    return match ($page) {
        'property' => 'property.php?' . http_build_query(['id' => $propertyId, 'lang' => $locale] + $filters),
        'favorites' => 'my-favorites.php?lang=' . $locale,
        default => 'index.php?' . http_build_query(['lang' => $locale] + $filters) . '#stay-' . $propertyId,
    };
}

function finishFavoriteIntent(PDO $pdo, array $query, int $userId): void
{
    $intent = activeFavoriteIntent($query);
    // Clear the request before saving so a refresh cannot replay it.
    unset($_SESSION['favorite_intent']);
    if ($intent === null) {
        return;
    }
    try {
        if (!(new Favorite($pdo))->add($userId, $intent['property_id'])) {
            $_SESSION['favorite_notice'] = 'favorite_unavailable';
        }
    } catch (PDOException $error) {
        error_log('Favorite update after authentication failed: ' . $error->getCode());
        $_SESSION['favorite_notice'] = 'favorite_failed';
    }
}
