<?php
// get_markers.php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Set proper JSON header
header('Content-Type: application/json');

//console.log("get_markers.php accessed with parameters: " . json_encode($_GET));

// Initialize error logging
function logError($message) {
    error_log(date('Y-m-d H:i:s') . " - " . $message . "\n", 3, 'map_errors.log');
}

try {
    require 'db_connection.php'; // Adjust path if needed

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

    $pgTownshipArray = implode(',', $townships);
    $pgPrecinctArray = implode(',', $precincts);
    $pgWardArray = implode(',', $wards);
    $pgSupervisorArray = implode(',', $supervisors);

    if ($lat_north === null || $lat_south === null || $lng_east === null || $lng_west === null) {
        throw new Exception('Missing or invalid parameters');
    }

    $markers = [];

    $townshipString = $pgTownshipArray;
    $precinctString = $pgPrecinctArray;
    $wardString = $pgWardArray;
    $supervisorString = $pgSupervisorArray;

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

    // =========================================================================
    // QUERY 1: REGISTERED VOTERS (Normalized via persons4.address_id -> addresses.oid_)
    // =========================================================================
    $params1 = [$lat_south, $lat_north, $lng_west, $lng_east, $pgPartyArray, $areaString];

    $query1 = sprintf(
        "SELECT 
                a.latitude, 
                a.longitude, 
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
                    COALESCE(' ' || NULLIF(a.unit_type, ''), '') || 
                    COALESCE(' ' || NULLIF(a.unit_num, ''), '')
                ) AS apartment,

                a.full_township AS township, 
                a.precinct AS precinct, 
                a.city_council_ward AS ward, 
                a.county_supervisor AS supervisor, 
                p.voterstatus AS voterstatus, 
                p.regn_num AS voterid,
                p.strong_voter AS strong_voter, 
                p.young_strong_voter AS young_strong_voter,
                p.needs_ride_to_poll AS needs_ride_to_poll, 
                p.township_trustee_clerk AS township_trustee_or_clerk,
                p.neighborhood_member_level AS neighborhood_member_level,
                a.neighborhood AS neighborhood_number

            FROM persons4 p
            INNER JOIN addresses a ON p.address_id = a.oid_

            WHERE a.latitude BETWEEN $1 AND $2
            AND a.longitude BETWEEN $3 AND $4
            AND a.latitude IS NOT NULL
            AND a.longitude IS NOT NULL
            AND p.party = ANY($5)
            AND (a.%s = ANY(string_to_array($6, ',')) OR $6 = 'all' OR $6 = '')",
        pg_escape_identifier($conn, $target_field)
    );

    // Apply substitution filter if 'regn_num' header was picked up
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
            'needs_ride_to_poll' => $row['needs_ride_to_poll'],
            'township_trustee_or_clerk' => $row['township_trustee_or_clerk'],
            'neighborhood_member_level' => $row['neighborhood_member_level'],
            'neighborhood_number' => $row['neighborhood_number'] ?? ''
        ];
    }
    pg_free_result($result1);


    // =========================================================================
    // QUERY 2: UNREGISTERED ADDRESSES (No linked record in persons4)
    // =========================================================================
    $params2 = [$lat_south, $lat_north, $lng_west, $lng_east, $areaString];

    if (in_array('NOT REGISTERED', $parties)) {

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
                    a.assessed_value AS assessed_value
                FROM addresses a
                LEFT JOIN persons4 p ON p.address_id = a.oid_

                WHERE p.address_id IS NULL
                AND a.latitude BETWEEN $1 AND $2
                AND a.longitude BETWEEN $3 AND $4
                AND a.latitude IS NOT NULL
                AND a.longitude IS NOT NULL
                AND ($5 = '' OR $5 = 'all' OR a.%s = ANY(string_to_array($5, ',')))
                AND (a.non_residence_entity IS NULL OR TRIM(a.non_residence_entity) = '')",
            pg_escape_identifier($conn, $target_field)
        );

        // Apply substitution filter if 'oid_' header was picked up
        if ($filterType === 'oid_' && !empty($filterIds)) {
            $pgIdArray = '{' . implode(',', array_map(function($id) { return '"' . addslashes($id) . '"'; }, $filterIds)) . '}';
            $params2[] = $pgIdArray;
            $query2 .= " AND a.oid_ = ANY($" . count($params2) . ")";
        }

        $query2 .= " ORDER BY a.longitude, a.latitude";

        $result2 = pg_query_params($conn, $query2, $params2);

        if (!$result2) {
            throw new Exception("Query 2 failed: " . pg_last_error($conn));
        }

        while ($row = pg_fetch_assoc($result2)) {
            $markers[] = [
                'latitude' => floatval($row['latitude']),
                'longitude' => floatval($row['longitude']),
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
                'needs_ride_to_poll' => '',
                'township_trustee_or_clerk' => '',
                'neighborhood_member_level' => '',
                'neighborhood_number' => $row['neighborhood_number'] ?? '',
                'assessed_value' => $row['assessed_value'] ?? ''
            ];
        }

        pg_free_result($result2);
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