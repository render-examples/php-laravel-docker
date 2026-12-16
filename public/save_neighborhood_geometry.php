<?php
// save_neighborhood_geometry.php
error_log("=== save_neighborhood_geometry.php START ===");

header('Content-Type: application/json');
require 'db_connection.php';

$conn = getDbConnection();
if (!$conn) {
    echo json_encode(['success' => false, 'error' => 'Database connection failed']);
    exit;
}

// Read raw incoming JSON post data payload
$input = json_decode(file_get_contents('php://input'), true);
$id = $input['id'] ?? null;
$coordinates = $input['coordinates'] ?? null; // Comes in from JS as [[lng, lat], [lng, lat]...]

if (!$id || !$coordinates || !is_array($coordinates)) {
    echo json_encode(['success' => false, 'error' => 'Invalid or missing data parameters']);
    exit;
}

try {
    // 1. Build out individual text elements "longitude latitude" for PostGIS
    // Crucial: PostGIS WKT ALWAYS expects Longitude first, then Latitude!
    $pointStrings = [];
    foreach ($coordinates as $coord) {
        $lng = $coord[0];
        $lat = $coord[1];
        $pointStrings[] = $lng . " " . $lat;
    }
    
    // 2. Synthesize the Well-Known Text (WKT) string format
    $wktPolygon = "POLYGON((" . implode(",", $pointStrings) . "))";
    error_log("Generated WKT String for ID $id: $wktPolygon");

    // 3. Sync legacy JSON text column to match your get_boundaries.php schema [lat, lng]
    $original_format_coords = array_map(function($pair) {
        return [$pair[1], $pair[0]]; // Flips [lng, lat] back to [lat, lng]
    }, $coordinates);
    
    // Drop the closed-loop tail point to preserve your original format array length
    array_pop($original_format_coords); 
    $jsonCoordsString = json_encode($original_format_coords);

    // Begin a safe database transaction block
    pg_query($conn, "BEGIN");

    // 4. Update the neighborhood boundary geometry shape in the database
    $query1 = "UPDATE neighborhood_boundaries 
               SET geom = ST_GeomFromText($1, 4326),
                   coordinates = $2
               WHERE id = $3";
    $res1 = pg_query_params($conn, $query1, array($wktPolygon, $jsonCoordsString, $id));
    
    if (!$res1) {
        throw new Exception("Boundary update failed: " . pg_last_error($conn));
    }

    // 5. Fetch the target neighborhood's neighborhood_number code identifier
    $nameQuery = "SELECT neighborhood_number FROM neighborhood_boundaries WHERE id = $1";
    $nameRes = pg_query_params($conn, $nameQuery, array($id));
    
    if (!$nameRes) {
        throw new Exception("Failed to fetch neighborhood identifier: " . pg_last_error($conn));
    }
    
    $neighborhoodRow = pg_fetch_assoc($nameRes);
    $neighborhoodNumber = $neighborhoodRow['neighborhood_number'] ?? null;

    if ($neighborhoodNumber) {
        // FIX STEP A: Wipe the tag from ANY address currently marked with this neighborhood number
        // This cleans up elements that were dragged out or left stranded in open space
        $clearQuery = "UPDATE addresses SET neighborhood = NULL WHERE neighborhood = $1";
        pg_query_params($conn, $clearQuery, array($neighborhoodNumber));

        // FIX STEP B: Re-evaluate and claim addresses that fall within the brand new geometry layout
        $spatialUpdateQuery = "
            UPDATE addresses a
            SET neighborhood = n.neighborhood_number
            FROM neighborhood_boundaries n
            WHERE n.id = $1
              AND ST_Contains(n.geom, ST_SetSRID(ST_Point(a.longitude::numeric, a.latitude::numeric), 4326))
        ";
        $res2 = pg_query_params($conn, $spatialUpdateQuery, array($id));
        
        if (!$res2) {
            throw new Exception("Addresses spatial calculation update failed: " . pg_last_error($conn));
        }
        
        /*
        // OPTIONAL BONUS STEP: If an address was dragged OUT of this neighborhood, it might now
        // reside inside an adjacent neighborhood. Let's let neighboring shapes claim orphans!
        $reclaimQuery = "
            UPDATE addresses a
            SET neighborhood = n.neighborhood_number
            FROM neighborhood_boundaries n
            WHERE a.neighborhood IS NULL
              AND n.layerType = 'neighborhoods'
              AND ST_Contains(n.geom, ST_SetSRID(ST_Point(a.longitude::numeric, a.latitude::numeric), 4326))
        ";
        pg_query($conn, $reclaimQuery);
        */
    }

    // Commit changes safely to PostgreSQL
    pg_query($conn, "COMMIT");
    
    echo json_encode(['success' => true]);
    error_log("Successfully updated neighborhood boundary id: $id and recalculated spatial address tags.");

} catch (Exception $e) {
    pg_query($conn, "ROLLBACK");
    error_log("Transaction Aborted / SQL Error: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

error_log("=== save_neighborhood_geometry.php END ===");
?>