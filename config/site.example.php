<?php

// Only a public server needs this. Copy it there to site.local.php and change the address.
// XAMPP works without it.
return [
    // The address of the home page. Stripe sends guests back to it.
    'url' => 'https://lamma.example.com',
    // true shows the demo note, locks the shared demo accounts and asks search engines not to list the site.
    'demo' => true,
    // Optional. A demo without an Esri key shows only the street map.
    'esri_key' => '',
];
