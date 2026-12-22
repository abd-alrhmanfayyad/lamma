<?php

function check(bool $condition, string $label): void
{
    // Throw so the runner still reaches its database cleanup.
    if (!$condition) {
        throw new RuntimeException($label);
    }
    echo "OK $label\n";
}
