<?php

function check(bool $condition, string $label): void
{
    // Throw so the runner still reaches its database cleanup.
    if (!$condition) {
        throw new RuntimeException($label);
    }
    // echo would send the headers, and after that PHP cannot change a session. The sign-in tests need one.
    fwrite(STDOUT, "OK $label\n");
}

// The page header normally defines this. The tests only need the name of the drawing.
function icon(string $name): void
{
    echo "[$name]";
}
