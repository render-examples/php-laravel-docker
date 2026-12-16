<?php
error_log("=== boundaries.php START ===");

require 'db_connection.php';
//error_log("Loaded db_connection.php");

$conn = getDbConnection();
if (!$conn) {
    error_log("DB CONNECTION FAILED");
    http_response_code(500);
    exit("DB connection failed");
}
//error_log("DB connection OK");

// Read type
$type = $_GET['type'] ?? 'township';
error_log("Type received: $type");

// Decide table + name column
switch ($type) {
    case 'precinct':
        $table = 'precinct_boundaries';
        $name_column = 'shortname';
        break;

    case 'supervisor':
        $table = 'supervisor_boundaries';
        $name_column = 'district_name';
        break;

    case 'township':
    default:
        $table = 'township_boundaries';
        $name_column = 'politicalname';
        break;

    case 'neighborhoods':
        $table = 'neighborhood_boundaries';
        $name_column = 'neighborhood_number';
        break;
}

//error_log("Using table: $table, name column: $name_column");

//// Build query
//$query = "SELECT $name_column AS name, coordinates, override_lat, override_lng FROM $table";
//error_log("Query: $query");

// 1. UPDATE: Add 'id' to the SELECT statement
$query = "SELECT id, $name_column AS name, coordinates, override_lat, override_lng FROM $table";
//error_log("Query: $query");

// Execute query
$result = pg_query($conn, $query);
if (!$result) {
    error_log("QUERY FAILED: " . pg_last_error($conn));
    http_response_code(500);
    exit("Query failed");
}
//error_log("Query executed OK");

// Process rows
$features = [];
$count = 0;

while ($row = pg_fetch_assoc($result)) {
    $count++;

    //if ($count <= 3) {
    //    error_log("Row $count sample: " . json_encode($row));
    //}

    $raw_coords = json_decode($row['coordinates'], true);

    if ($raw_coords === null) {
        error_log("JSON decode failed for row $count: " . $row['coordinates']);
        continue;
    }

    $geojson_coords = array_map(function($pair) {
        return [$pair[1], $pair[0]];
    }, $raw_coords);

    //$properties = ['name' => $row['name']];

    // 2. UPDATE: Include 'id' inside the properties array
    $properties = [
        'id' => $row['id'], // Grab the primary key from the DB
        'name' => $row['name']
    ];

    if (!empty($row['override_lat']) && !empty($row['override_lng'])) {
        $properties['override_lat'] = (float)$row['override_lat'];
        $properties['override_lng'] = (float)$row['override_lng'];
    }

    $features[] = [
        'type' => 'Feature',
        'properties' => $properties,
        'geometry' => [
            'type' => 'Polygon',
            'coordinates' => [ $geojson_coords ]
        ]
    ];
}

error_log("Total features built: $count");

header('Content-Type: application/json');
echo json_encode([
    'type' => 'FeatureCollection',
    'features' => $features
]);

error_log("=== boundaries.php END ===");
?>
