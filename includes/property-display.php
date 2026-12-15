<?php

function displayAmount(string $amount): string
{
    return rtrim(rtrim(number_format((float) $amount, 3, '.', ','), '0'), '.');
}
