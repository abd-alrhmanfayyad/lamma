<?php

function displayAmount(string $amount): string
{
    // Format the original digits directly to avoid rounding the amount.
    [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
    $whole = preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/', ',', $whole);
    $fraction = rtrim($fraction, '0');
    return $whole . ($fraction === '' ? '' : '.' . $fraction);
}
