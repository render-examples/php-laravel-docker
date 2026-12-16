<?php
// HowardCounty.php
$countyConfig = [
    'fips'        => '19089',
    'slug'        => 'howard',
    'name'        => 'Howard County',
    'center'      => ['lat' => 43.3580, 'lng' => -92.3190], // Centered near Cresco
    'zoom'        => 11.3,
    'mapId'       => 'd2dc915212929407d8b8bd36',
    'defaultView' => 'precinct',
];

require __DIR__ . '/CountyMap.php';