<?php
error_log("=== boundaries.php START ===");

require 'db_connection.php';

$conn = getDbConnection();
if (!$conn) {
    error_log("DB CONNECTION FAILED");
    http_response_code(500);
    exit("DB connection failed");
}

// Read and validate parameters
$type = $_GET['type'] ?? 'township';
$county_fips = $_GET['county_fips'] ?? '19191';

if (!preg_match('/^\d{5}$/', $county_fips)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Invalid county_fips']);
    exit;
}

error_log("Type received: $type | County FIPS: $county_fips");

// Decide table + name column + optional columns + whether table has county_fips
$filter_by_county = true;
$extra_select = ", override_lat, override_lng";

switch ($type) {
    case 'precinct':
        $table = 'precinct_boundaries';
        $name_column = 'shortname';
        break;

    case 'supervisor':
        $table = 'supervisor_boundaries';
        $name_column = 'district_name';
        break;

    case 'ward':
        $table = 'ward_boundaries';
        $name_column = 'politicalname';
        $extra_select = ", city_name, ward_number, NULL::double precision AS override_lat, NULL::double precision AS override_lng";
        break;

    case 'neighborhoods':
        $table = 'neighborhood_boundaries';
        $name_column = 'neighborhood_number';
        $filter_by_county = false;
        break;

    case 'township':
    default:
        $table = 'township_boundaries';
        $name_column = 'politicalname';
        break;
}

// Build and execute query using PostGIS GeoJSON output
if ($filter_by_county) {
    $query = "SELECT id, $name_column AS name, ST_AsGeoJSON(geom) AS geojson $extra_select
              FROM $table
              WHERE county_fips = $1
              ORDER BY id";
    $result = pg_query_params($conn, $query, [$county_fips]);
} else {
    $query = "SELECT id, $name_column AS name, ST_AsGeoJSON(geom) AS geojson $extra_select
              FROM $table
              ORDER BY id";
    $result = pg_query($conn, $query);
}

if (!$result) {
    error_log("QUERY FAILED: " . pg_last_error($conn));
    http_response_code(500);
    exit("Query failed");
}

// Process rows
$features = [];
$count = 0;

while ($row = pg_fetch_assoc($result)) {
    $count++;

    $geometry = json_decode($row['geojson'], true);

    if (!is_array($geometry) || empty($geometry['type']) || empty($geometry['coordinates'])) {
        error_log("GeoJSON decode failed for row $count: " . ($row['geojson'] ?? 'null'));
        continue;
    }

    $properties = [
        'id' => (int)$row['id'],
        'name' => $row['name']
    ];

    if (!empty($row['city_name'])) {
        $properties['city_name'] = $row['city_name'];
    }
    if (!empty($row['ward_number'])) {
        $properties['ward_number'] = $row['ward_number'];
    }
    if (!empty($row['override_lat']) && !empty($row['override_lng'])) {
        $properties['override_lat'] = (float)$row['override_lat'];
        $properties['override_lng'] = (float)$row['override_lng'];
    }

    $features[] = [
        'type' => 'Feature',
        'properties' => $properties,
        'geometry' => $geometry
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