<?php
// get_markers.php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');

function logError($message) {
    error_log(date('Y-m-d H:i:s') . " - " . $message . "\n", 3, 'map_errors.log');
}

try {
    require 'db_connection.php';

    $conn = getDbConnection();

    $lat_north = $_GET['north'] ?? null;
    $lat_south = $_GET['south'] ?? null;
    $lng_east = $_GET['east'] ?? null;
    $lng_west = $_GET['west'] ?? null;
    $parties = $_GET['parties'] ?? [];
    $rawTownships = $_GET['townships'] ?? '';
    $townships = array_filter(array_map('trim', explode(',', $rawTownships)));
    $rawPrecincts = $_GET['precincts'] ?? '';
    $precincts = array_filter(array_map('trim', explode(',', $rawPrecincts)));
    $rawWards = $_GET['wards'] ?? '';
    $wards = array_filter(array_map('trim', explode(',', $rawWards)));
    $rawSupervisors = $_GET['supervisors'] ?? '';
    $supervisors = array_filter(array_map('trim', explode(',', $rawSupervisors)));

    $pgPartyArray = '{' . implode(',', array_map(function($s) { return '"' . $s . '"'; }, $parties)) . '}';

    $townshipString = implode(',', $townships);
    $precinctString = implode(',', $precincts);
    $wardString = implode(',', $wards);
    $supervisorString = implode(',', $supervisors);

    if ($lat_north === null || $lat_south === null || $lng_east === null || $lng_west === null) {
        throw new Exception('Missing or invalid parameters');
    }

    $markers = [];

    switch (true) {
        case (!empty($townshipString)):
            $areaString = $townshipString;
            $target_field = 'full_township';
            break;
        case (!empty($precinctString)):
            $areaString = $precinctString;
            $target_field = 'precinct';
            break;
        case (!empty($wardString)):
            $areaString = $wardString;
            $target_field = 'city_council_ward';
            break;
        case (!empty($supervisorString)):
            $areaString = $supervisorString;
            $target_field = 'county_supervisor';
            break;
        default:
            $areaString = 'all';
            $target_field = 'full_township';
            break;
    }

    // =========================================================================
    // CHECK FOR CUSTOM FILTER SUBSTITUTION FILE
    // =========================================================================
    $filterFilePath = 'C:\\Apache24\\custom_filters\\target_list.csv';
    $filterType = null; // Will store 'regn_num' or 'oid_' if found
    $filterIds = [];

    if (file_exists($filterFilePath) && is_readable($filterFilePath)) {
        $handle = fopen($filterFilePath, 'r');
        if ($handle !== false) {
            $header = fgetcsv($handle, 0, ",", "\"", "\\");
            if ($header !== false) {
                $header = array_map('trim', $header);

                $regnIndex = array_search('regn_num', $header);
                $oidIndex = array_search('oid_', $header);

                if ($regnIndex !== false) {
                    $filterType = 'regn_num';
                    while (($row = fgetcsv($handle, 0, ",", "\"", "\\")) !== false) {
                        if (isset($row[$regnIndex]) && trim($row[$regnIndex]) !== '') {
                            $filterIds[] = trim($row[$regnIndex]);
                        }
                    }
                } elseif ($oidIndex !== false) {
                    $filterType = 'oid_';
                    while (($row = fgetcsv($handle, 0, ",", "\"", "\\")) !== false) {
                        if (isset($row[$oidIndex]) && trim($row[$oidIndex]) !== '') {
                            $filterIds[] = trim($row[$oidIndex]);
                        }
                    }
                }
            }
            fclose($handle);
        }
    }
    // =========================================================================

    $paramsLog = [
        $_GET['north'] ?? null,
        $_GET['south'] ?? null,
        $_GET['east'] ?? null,
        $_GET['west'] ?? null,
        $pgPartyArray,
        $townshipString,
        $precinctString,
        $wardString,
        $supervisorString,
        $_SERVER['REMOTE_ADDR'] ?? null,
        $_SERVER['HTTP_USER_AGENT'] ?? null
    ];

    $queryLog = "
        INSERT INTO marker_request_log (
            lat_north, lat_south, lng_east, lng_west, party, township,
            precinct, ward, supervisor, ip_address, user_agent
        ) VALUES (
            $1, $2, $3, $4, $5,
            $6, $7, $8, $9, $10, $11
        )
    ";

    pg_query_params($conn, $queryLog, $paramsLog);

    $escapedTargetField = pg_escape_identifier($conn, $target_field);

    // =========================================================================
    // QUERY 1: REGISTERED VOTERS (Joined to addresses & optional complex_units)
    // =========================================================================
    $params1 = [$lat_south, $lat_north, $lng_west, $lng_east, $pgPartyArray, $areaString];

    $query1 = sprintf(
        "SELECT 
                a.latitude, 
                a.longitude, 
                a.oid_ AS address_id,
                p.unit_id,
                p.first_name, 
                p.last_name, 
                p.party,
                CONCAT_WS(' ',
                    NULLIF(COALESCE(a.house_num::text, '') || COALESCE(TRIM(a.house_suffix), ''), ''),
                    NULLIF(TRIM(a.pre_dir), ''),
                    NULLIF(TRIM(a.street_name), ''),
                    NULLIF(TRIM(a.street_type), ''),
                    NULLIF(TRIM(a.post_dir), '')
                ) AS address,
                TRIM(
                    COALESCE(' ' || NULLIF(COALESCE(cu.unit_type, a.unit_type), ''), '') || 
                    COALESCE(' ' || NULLIF(COALESCE(cu.unit_num, a.unit_num), ''), '')
                ) AS apartment,
                a.full_township AS township, 
                a.precinct AS precinct, 
                a.city_council_ward AS ward, 
                a.county_supervisor AS supervisor, 
                p.voterstatus AS voterstatus, 
                p.regn_num AS voterid,
                p.strong_voter AS strong_voter, 
                p.young_strong_voter AS young_strong_voter,
                --p.needs_ride_to_poll AS needs_ride_to_poll, 
                --p.township_trustee_clerk AS township_trustee_or_clerk,
                p.neighborhood_member_level AS neighborhood_member_level,
                a.neighborhood AS neighborhood_number

            FROM persons4 p
            INNER JOIN addresses a ON p.address_id = a.oid_
            LEFT JOIN complex_units cu ON cu.unit_id = p.unit_id

            WHERE a.latitude BETWEEN $1 AND $2
            AND a.longitude BETWEEN $3 AND $4
            AND a.latitude IS NOT NULL
            AND a.longitude IS NOT NULL
            AND p.party = ANY($5)
            AND (a.%s = ANY(string_to_array($6, ',')) OR $6 = 'all' OR $6 = '')",
        $escapedTargetField
    );

    if ($filterType === 'regn_num' && !empty($filterIds)) {
        $pgIdArray = '{' . implode(',', array_map(function($id) { return '"' . addslashes($id) . '"'; }, $filterIds)) . '}';
        $params1[] = $pgIdArray;
        $query1 .= " AND p.regn_num = ANY($" . count($params1) . ")";
    }

    $query1 .= " ORDER BY a.longitude, a.latitude";

    $result1 = pg_query_params($conn, $query1, $params1);

    if (!$result1) {
        logError('PG error: ' . pg_last_error($conn));
        throw new Exception("Query 1 failed: " . pg_last_error($conn));
    }

    while ($row = pg_fetch_assoc($result1)) {
        $markers[] = [
            'latitude' => floatval($row['latitude']),
            'longitude' => floatval($row['longitude']),
            'address_id' => $row['address_id'],
            'unit_id' => $row['unit_id'] ?? null,
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'party' => trim($row['party']),
            'address' => $row['address'],
            'apartment' => $row['apartment'] !== '' ? ' ' . $row['apartment'] : '',
            'township' => $row['township'] ?? '',
            'precinct' => $row['precinct'] ?? '',
            'ward' => $row['ward'] ?? '',
            'supervisor' => $row['supervisor'] ?? '',
            'voterstatus' => $row['voterstatus'],
            'voterid' => $row['voterid'],
            'strong_voter' => $row['strong_voter'],
            'young_strong_voter' => $row['young_strong_voter'],
            // 'needs_ride_to_poll' => $row['needs_ride_to_poll'],
            // 'township_trustee_or_clerk' => $row['township_trustee_or_clerk'],
            'neighborhood_member_level' => $row['neighborhood_member_level'],
            'neighborhood_number' => $row['neighborhood_number'] ?? ''
        ];
    }
    pg_free_result($result1);

    // =========================================================================
    // UNREGISTERED MARKERS (Single-Family Addresses + Complex Units)
    // =========================================================================
    if (in_array('NOT REGISTERED', $parties)) {

        // ---------------------------------------------------------------------
        // QUERY 2: UNREGISTERED NON-COMPLEX ADDRESSES
        // ---------------------------------------------------------------------
        $params2 = [$lat_south, $lat_north, $lng_west, $lng_east, $areaString];

        $query2 = sprintf(
            "SELECT
                    a.latitude,
                    a.longitude,
                    a.oid_,
                    CONCAT_WS(' ',
                        NULLIF(COALESCE(a.house_num::text, '') || COALESCE(TRIM(a.house_suffix), ''), ''),
                        NULLIF(TRIM(a.pre_dir), ''),
                        NULLIF(TRIM(a.street_name), ''),
                        NULLIF(TRIM(a.street_type), ''),
                        NULLIF(TRIM(a.post_dir), '')
                    ) AS address,
                    TRIM(
                        COALESCE(' ' || NULLIF(a.unit_type, ''), '') ||
                        COALESCE(' ' || NULLIF(a.unit_num, ''), '')
                    ) AS apartment,
                    a.full_township AS township,
                    a.precinct AS precinct,
                    a.city_council_ward AS ward,
                    a.county_supervisor AS supervisor,
                    a.neighborhood AS neighborhood_number,
                    a.assessed_value AS assessed_value,
                    (po.address_id IS NOT NULL) AS has_property_owner,
                    po.property_address,
                    po.tax_district,
                    po.primary_owner,
                    po.seller,
                    po.buyer,
                    po.sales_condition,
                    po.sale_date

                FROM addresses a
                LEFT JOIN property_owners po ON po.address_id = a.oid_

                WHERE a.latitude BETWEEN $1 AND $2
                    AND a.longitude BETWEEN $3 AND $4
                    AND a.latitude IS NOT NULL
                    AND a.longitude IS NOT NULL
                    AND ($5 = '' OR $5 = 'all' OR a.%s = ANY(string_to_array($5, ',')))
                    AND (a.non_residence_entity IS NULL OR TRIM(a.non_residence_entity) = '')
                    AND NOT EXISTS (
                        SELECT 1 FROM persons4 p WHERE p.address_id = a.oid_
                    )
                    AND NOT EXISTS (
                        SELECT 1 FROM complex_units cu WHERE cu.address_id = a.oid_
                    )",
            $escapedTargetField
        );

        if ($filterType === 'oid_' && !empty($filterIds)) {
            $pgIdArray = '{' . implode(',', array_map(function($id) { return '"' . addslashes($id) . '"'; }, $filterIds)) . '}';
            $params2[] = $pgIdArray;
            $query2 .= " AND a.oid_ = ANY($" . count($params2) . ")";
        }

        $query2 .= " ORDER BY a.longitude, a.latitude";

        $result2 = pg_query_params($conn, $query2, $params2);

        if (!$result2) {
            logError('PG error (Query 2): ' . pg_last_error($conn));
            throw new Exception("Query 2 failed: " . pg_last_error($conn));
        }

        while ($row = pg_fetch_assoc($result2)) {
            $markers[] = [
                'latitude' => floatval($row['latitude']),
                'longitude' => floatval($row['longitude']),
                'address_id' => $row['oid_'],
                'unit_id' => null,
                'first_name' => '',
                'last_name' => '',
                'party' => 'NOT REGISTERED',
                'address' => $row['address'],
                'apartment' => $row['apartment'] !== '' ? ' ' . $row['apartment'] : '',
                'township' => $row['township'] ?? '',
                'precinct' => $row['precinct'] ?? '',
                'ward' => $row['ward'] ?? '',
                'supervisor' => $row['supervisor'] ?? '',
                'voterstatus' => '',
                'voterid' => $row['oid_'],
                'strong_voter' => '',
                'young_strong_voter' => '',
                // 'needs_ride_to_poll' => '',
                // 'township_trustee_or_clerk' => '',
                'neighborhood_member_level' => '',
                'neighborhood_number' => $row['neighborhood_number'] ?? '',
                'assessed_value' => $row['assessed_value'] ?? '',
                'has_property_owner' => ($row['has_property_owner'] === 't'),
                'property_address' => $row['property_address'] ?? '',
                'tax_district' => $row['tax_district'] ?? '',
                'primary_owner' => $row['primary_owner'] ?? '',
                'seller' => $row['seller'] ?? '',
                'buyer' => $row['buyer'] ?? '',
                'sales_condition' => $row['sales_condition'] ?? '',
                'sale_date' => $row['sale_date'] ?? '',
            ];
        }
        pg_free_result($result2);

        // ---------------------------------------------------------------------
        // QUERY 3: UNREGISTERED APARTMENT UNITS IN COMPLEX_UNITS
        // ---------------------------------------------------------------------
        $params3 = [$lat_south, $lat_north, $lng_west, $lng_east, $areaString];

        $query3 = sprintf(
            "SELECT
                    a.latitude,
                    a.longitude,
                    a.oid_,
                    cu.unit_id,
                    CONCAT_WS(' ',
                        NULLIF(COALESCE(a.house_num::text, '') || COALESCE(TRIM(a.house_suffix), ''), ''),
                        NULLIF(TRIM(a.pre_dir), ''),
                        NULLIF(TRIM(a.street_name), ''),
                        NULLIF(TRIM(a.street_type), ''),
                        NULLIF(TRIM(a.post_dir), '')
                    ) AS address,
                    TRIM(
                        COALESCE(' ' || NULLIF(cu.unit_type, ''), '') ||
                        COALESCE(' ' || NULLIF(cu.unit_num, ''), '')
                    ) AS apartment,
                    a.full_township AS township,
                    a.precinct AS precinct,
                    a.city_council_ward AS ward,
                    a.county_supervisor AS supervisor,
                    a.neighborhood AS neighborhood_number,
                    a.assessed_value AS assessed_value,
                    (po.address_id IS NOT NULL) AS has_property_owner,
                    po.property_address,
                    po.tax_district,
                    po.primary_owner,
                    po.seller,
                    po.buyer,
                    po.sales_condition,
                    po.sale_date

                FROM complex_units cu
                INNER JOIN addresses a ON a.oid_ = cu.address_id
                LEFT JOIN property_owners po ON po.address_id = a.oid_

                WHERE cu.unit_status = 'active'
                    AND a.latitude BETWEEN $1 AND $2
                    AND a.longitude BETWEEN $3 AND $4
                    AND a.latitude IS NOT NULL
                    AND a.longitude IS NOT NULL
                    AND ($5 = '' OR $5 = 'all' OR a.%s = ANY(string_to_array($5, ',')))
                    AND NOT EXISTS (
                        SELECT 1 FROM persons4 p WHERE p.unit_id = cu.unit_id
                    )",
            $escapedTargetField
        );

        if ($filterType === 'oid_' && !empty($filterIds)) {
            $pgIdArray = '{' . implode(',', array_map(function($id) { return '"' . addslashes($id) . '"'; }, $filterIds)) . '}';
            $params3[] = $pgIdArray;
            $query3 .= " AND a.oid_ = ANY($" . count($params3) . ")";
        }

        $query3 .= " ORDER BY a.longitude, a.latitude, cu.unit_num";

        $result3 = pg_query_params($conn, $query3, $params3);

        if (!$result3) {
            logError('PG error (Query 3): ' . pg_last_error($conn));
            throw new Exception("Query 3 failed: " . pg_last_error($conn));
        }

        while ($row = pg_fetch_assoc($result3)) {
            $markers[] = [
                'latitude' => floatval($row['latitude']),
                'longitude' => floatval($row['longitude']),
                'address_id' => $row['oid_'],
                'unit_id' => $row['unit_id'],
                'first_name' => '',
                'last_name' => '',
                'party' => 'NOT REGISTERED',
                'address' => $row['address'],
                'apartment' => $row['apartment'] !== '' ? ' ' . $row['apartment'] : '',
                'township' => $row['township'] ?? '',
                'precinct' => $row['precinct'] ?? '',
                'ward' => $row['ward'] ?? '',
                'supervisor' => $row['supervisor'] ?? '',
                'voterstatus' => '',
                'voterid' => 'UNIT_' . $row['unit_id'],
                'strong_voter' => '',
                'young_strong_voter' => '',
                // 'needs_ride_to_poll' => '',
                //'township_trustee_or_clerk' => '',
                'neighborhood_member_level' => '',
                'neighborhood_number' => $row['neighborhood_number'] ?? '',
                'assessed_value' => $row['assessed_value'] ?? '',
                'has_property_owner' => ($row['has_property_owner'] === 't'),
                'property_address' => $row['property_address'] ?? '',
                'tax_district' => $row['tax_district'] ?? '',
                'primary_owner' => $row['primary_owner'] ?? '',
                'seller' => $row['seller'] ?? '',
                'buyer' => $row['buyer'] ?? '',
                'sales_condition' => $row['sales_condition'] ?? '',
                'sale_date' => $row['sale_date'] ?? '',
            ];
        }
        pg_free_result($result3);
    }

    echo json_encode([
        'success' => true,
        'count' => count($markers),
        'markers' => $markers
    ]);

} catch (Exception $e) {
    logError($e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>