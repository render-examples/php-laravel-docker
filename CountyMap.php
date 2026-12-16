<?php
// Config and globals remain the same
$GLOBALS['dbConnection'] = null;

// Add viewport-based caching
class ViewportCache {
  private static $cacheFile = 'viewport_cache.json';
  private static $cacheDuration = 300; // 5 minutes
    
  public static function getCacheKey($bounds) {
    return md5(json_encode($bounds));
  }
    
  public static function get($bounds) {
    if (!file_exists(self::$cacheFile)) {
      return null;
    }
        
    $cacheData = json_decode(file_get_contents(self::$cacheFile), true);
    $cacheKey = self::getCacheKey($bounds);
        
    if (!isset($cacheData[$cacheKey]) || (time() - $cacheData[$cacheKey]['timestamp'] > self::$cacheDuration)) {
      return null;
      }
        
    return $cacheData[$cacheKey]['data'];
   }
    
  public static function set($bounds, $data) {
    $cacheData = [];
    if (file_exists(self::$cacheFile)) {
      $cacheData = json_decode(file_get_contents(self::$cacheFile), true);
    }
        
    $cacheKey = self::getCacheKey($bounds);
    $cacheData[$cacheKey] = [
      'timestamp' => time(),
      'data' => $data
    ];
        
    file_put_contents(self::$cacheFile, json_encode($cacheData));
  }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title><?= htmlspecialchars($countyConfig['name'] ?? 'Winneshiek County', ENT_QUOTES, 'UTF-8') ?></title>
<style>
  html, body {
    height: 100%;
    margin: 0;
    padding: 0;
  }

  #hamburger-btn {
    position: fixed;
    top: 10px;
    left: 10px;
    z-index: 9999;
    background: #333;
    color: white;
    padding: 10px;
    border: none;
    cursor: pointer;
    border-radius: 5px;
    font-size: 36px;
  }

  #filter-panel {
    position: fixed;
    top: 50px;
    left: 10px;
    background: white;
    padding: 15px;
    border: 1px solid #ccc;
    box-shadow: 0 2px 4px rgba(0,0,0,0.3);
    display: none; /* Hidden by default */
    z-index: 10000;
    max-height: 80vh; /* Prevent it from covering the whole screen */
    overflow-y: auto; /* Scroll if content is too long */
    width: 800px; /* Keep it small so the map remains visible */
  }

  #loading-message {
    position: absolute;
    bottom: 5px;       /* anchor to bottom */
    right: 8px;        /* anchor to right */
    text-align: right; /* right-justify text */
    font-size: 48px;   /* 4x bigger than 12px */
    color: #ffcc00;    /* highlight color */
    display: none;     /* hidden by default */
    animation: flash 1s infinite; /* flashing animation */
  }

  @keyframes flash {
    0%, 50%, 100% { opacity: 1; }
    25%, 75% { opacity: 0; }
  }

  #viewSelector,
  #areaSelector,
  label[for="viewSelector"],
  label[for="areaSelector"] {
    font-family: 'Segoe UI', sans-serif;   /* Choose your typeface */
    font-size: 24px;                       /* Adjust size */
    font-weight: 500;                      /* Semi-bold for clarity */
    color: #333;                           /* A crisp, legible color */
  }

  .party-filters label {
    font-family: 'Roboto', sans-serif;  /* or 'Roboto', 'Segoe UI', etc. */
    font-size: 24px;                        /* Adjust as needed */
    font-weight: 500;                       /* Medium weight */
    color: #333;                            /* Dark text for clarity */
    line-height: 1.4;                       /* Improves readability */
    margin-bottom: 6px                    /* Space between labels */
    }

  .label.democrats {
    color: #1e90ff; /* Dodger Blue for Democrats */
  }

  .label.republican {
    color: #d32f2f; /* Republican Red */
  }

  .label.noparty {
    color: #D8BFD8;
  }

  .label.others {
    color: #008000; /* Green */
  }

  .label.not-registered {
    color: #FFFF00; /* Yellow */
  }

  .label.property-owner {
   color: #FF69B4; /* Hot Pink */
  }

  .neighborhood-filter label {
    font-family: 'Roboto', sans-serif;  /* or 'Roboto', 'Segoe UI', etc. */
    font-size: 14px;                        /* Adjust as needed */
    font-weight: 500;                       /* Medium weight */
    color: #333;                            /* Dark text for clarity */
    line-height: 1.4;                       /* Improves readability */
    margin-bottom: 6px                    /* Space between labels */
  }

  .voterstatus-filter label {
    font-family: 'Roboto', sans-serif;  /* or 'Roboto', 'Segoe UI', etc. */
    font-size: 14px;                        /* Adjust as needed */
    font-weight: 500;                       /* Medium weight */
    color: #333;                            /* Dark text for clarity */
    line-height: 1.4;                       /* Improves readability */
    margin-bottom: 6px                    /* Space between labels */
  }

  .township-label {
    font-size: 48px;              /* 4x larger than the default 12px */
    font-weight: 600;
    color: rgba(34, 34, 34, 0.25); /* transparent text (25% opacity) */
    background: rgba(255, 255, 255, 0.25); /* optional: lighter background */
    border: none;                 /* optional: remove border if you want it cleaner */
    padding: 2px 6px;
    border-radius: 4px;
    pointer-events: none;         /* let clicks fall through to polygon */
  }

  #map {
      position: relative;
      height: 100vh; /* Full height */
      width: 100%; /* Full width */
  }

  .custom-marker {
      cursor: pointer;
      position: relative;

      /* UPDATE: Stop the invisible parent element bounding box from blocking clicks */
      pointer-events: none !important;      
  }

  .custom-marker svg {
      position: absolute;
      transform: translate(-50%, -100%);
      transition: all 0.2s ease-in-out;

      /* UPDATE: Force mouse interactions to only track directly on the visible SVG art */
      pointer-events: auto !important;      
  }

  .custom-marker:hover svg {
      transform: translate(-50%, -100%) scale(1.2);
      z-index: 1001 !important;
  }

  /* 09-10-25 Voter Detail */
  .voter-modal {
    position: fixed;
    top: 10%;
    left: 50%;
    transform: translateX(-50%);
    background: white;
    border: 1px solid #ccc;
    padding: 1rem;
    z-index: 9999; /* Keeps it floating above the map canvas */
    box-shadow: 0 2px 10px rgba(0,0,0,0.3);
    display: none; /* Hidden by default */
  }

  .voter-modal.hidden {
    display: none;
  }

  /* FIX: Corrected the typo from .vpter=modal.visible to standard syntax */
  .voter-modal.visible {
    display: block !important;
  }

  /* Generic helper class for visibility switching elsewhere */
  .hidden {
    display: none !important;
  }

  /* Turf */
  .turf-modal {
    display: none;
    position: fixed;
    z-index: 9999;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.4);
  }

  .turf-modal.modal-content {
    background: white;
    padding: 20px;
    width: 350px;
    border-radius: 8px;
    text-align: center;

    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
  }

  .turf-modal.close {
    float: right;
    font-size: 24px;
    cursor: pointer;
  }

  #drawTooltip {
    position: fixed;
    top: 70px;
    left: 50%;
    transform: translateX(-50%);
    background: rgba(0, 0, 0, 0.75);
    color: #fff;
    padding: 6px 10px;
    border-radius: 4px;
    font-size: 14px;
    pointer-events: none;
    display: none;
    z-index: 99999;
  }

  #drawRectangleBtn {
    position: fixed;
    bottom: 60px;        /* sits above debugOverlay */
    left: 10px;          /* same alignment as debugOverlay */
    z-index: 20000;      /* above filter panel */
    
    background: #fff;
    border: 2px solid #fff;
    border-radius: 3px;
    padding: 0 8px;
    height: 40px;
    line-height: 40px;
    font-size: 14px;
    font-family: Roboto, Arial, sans-serif;
    color: #444;
    cursor: pointer;
    box-shadow: 0 2px 6px rgba(0,0,0,0.3);

    display: flex;
    align-items: center;
    justify-content: center;
    user-select: none;
  }

  #drawRectangleBtn:hover {
    background: #f0f0f0;
  }

  #debugOverlay {
    position: fixed;
    bottom: 10px;
    left: 10px;
    background: rgba(0, 0, 0, 0.7);
    color: #fff;
    padding: 8px 12px;
    font-size: 12px;
    border-radius: 4px;
    z-index: 9999;
    pointer-events: none;
  }
</style>

</head>
<body>
  <!-- Hamburger menu button -->
  <button id="hamburger-btn">☰ Filters</button>

  <!-- Hidden filters container -->
  <div id="filter-panel">
    <!-- View Selector Dropdown -->
    <label for="viewSelector">Current View:</label>
    <select id="viewSelector">
      <option value="precinct">Voting Precincts</option>
      <option value="township">Townships</option>
      <option value="ward">Wards</option>
      <option value="supervisor">Supervisors</option>
    </select>

    <!-- Area Options Dropdown -->
    <label for="areaSelector">Select Area:</label>
    <select id="areaSelector"></select>

    <div class="party-filters">
      <label class="label democrats"><input type="checkbox" value="DEM" id="filter-dem"> Democrats</label>
      <label class="label republican"><input type="checkbox" value="REP" id="filter-rep"> Republicans</label>
      <label class="label noparty"><input type="checkbox" value="NP" id="filter-np"> No Party</label>
      <label class="label others"><input type="checkbox" value="OTH" id="filter-oth"> Others</label>
      <label class="label not-registered"><input type="checkbox" value="NOT REGISTERED" id="filter-nr"> Not registered</label>
    </div>

    <!-- ✅ New Neighborhoods checkbox -->
    <div class="neighborhood_number-filter">
      <label><input type="checkbox" value="Neighborhood_Number_Only" id="filter-neighborhoods"> View Neighborhoods</label>
    </div>

    <div class="strong-voter-filters">
      <label class="label strongvoters"><input type="checkbox" value="Strong" id="filter-strongvoters"> Strong Voters Only</label>
    </div>

    <div class="young-strong-voter-filters">
      <label class="label youngstrongvoters"><input type="checkbox" value="YoungStrong" id="filter-youngstrongvoters"> Young Strong Voters Only (under 28)</label>  
    </div>

    <div class="voterstatus-filter">
      <label class="label inactivevoters"><input type="checkbox" value="Inactive" id="filter-voterstatus"> Inactive Voters Only (any party)</label>
    </div>

    <!--
    <div class="needs-ride-filter">
      <label><input type="checkbox" value="NeedsRide" id="filter-needs-ride"> Needs Ride to Poll</label>
    </div>
    
    <div class="Township Trustee or Clerk">
      <label><input type="checkbox" value="TrusteeClerk" id="filter-trustee-clerk"> Township Trustee or Clerk</label>
    </div>
    -->    

    <div class="Neighborhood Member Level">
      <label><input type="checkbox" value="NeighborhoodMember" id="filter-neighborhood-member"> Neighborhood Member</label>   
    </div>

    <!-- Loading message element -->
    <div id="loading-message">⏳ Loading markers...</div>
  </div> <!-- end of filter-panel -->

  <button id="drawRectangleBtn">Draw Turf</button>

  <div id="drawTooltip" style="
    position: fixed;
    top: 20px;
    left: 50%;
    transform: translateX(-50%);
    background: rgba(0,0,0,0.75);
    color: #fff;
    padding: 6px 10px;
    border-radius: 4px;
    font-size: 14px;
    pointer-events: none;
    display: none;
    z-index: 9999;
  ">Click to start turf</div>

<div id="debugOverlay">Debug overlay is active</div>
  
  <div id="map"></div>

  <!-- 09-10-25 Voter Detail -->
  <!-- Modal container -->
  <div id="voter-modal" class="voter-modal hidden">
    <button class="close-button">x</button>
    <div class="modal-content"></div>
    <div class="modal-name"></div>
    <div class="modal-party"></div>
    <div class="modal-status"></div>
    <div class="modal-birthdate"></div>
    <div class="modal-age"></div>
    <div class="modal-general_election_history"></div>
    <div class="modal-strong_voter"></div>
    <div class="modal-young_strong_voter"></div>
  </div>

  <div id="progressWindow" style="
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    background: white;
    border: 1px solid #ccc;
    padding: 20px;
    z-index: 9999;
    display: none;
    box-shadow: 0 0 10px rgba(0,0,0,0.2);
    text-align: center;
  ">
    <div style="margin-bottom: 10px;">Updating markers…</div>
    <progress id="progressBar" value="0" max="100" style="width: 250px;"></progress>
  </div>

  <div id="turfModal" class="turf-modal">
    <div class="modal-content">
      <span id="turfClose" class="close">&times;</span>
      <h2>Turf Summary</h2>
      <div id="turfResults"></div>
      <button id="downloadTurfBtn">Download Turf CSV</button>
    </div>
  </div>

  <div id="neighborhood-edit-panel" style="display: none; position: fixed; bottom: 20px; left: 50%; transform: translateX(-50%); background: white; padding: 15px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.3); z-index: 10000; text-align: center; border: 2px solid #FF8C00;">
    <h4 id="edit-panel-title" style="margin: 0 0 10px 0; font-family: Arial; color: #333;">Editing Neighborhood</h4>
    <button onclick="savePolygonChanges()" style="background: #008000; color: white; border: 0; padding: 8px 15px; font-weight: bold; margin-right: 10px; cursor: pointer; border-radius: 4px;">Save Layout</button>
    <button onclick="cancelPolygonChanges()" style="background: #FF0000; color: white; border: 0; padding: 8px 15px; font-weight: bold; cursor: pointer; border-radius: 4px;">Cancel</button>
  </div> 

  <script>
    // Declare global filter sets near the top of your script
    window.activeFilters = new Set(); // includes DEM, REP, Strong, YoungStrong, etc.
    window.currentViewType = null; // 'precinct', 'township', etc.
    window.selectedAreaValue = null; // e.g., 'Franklin 1'

    // Positions hamburger-btn
    document.getElementById('hamburger-btn').addEventListener('click', function() {
      const filterPanel = document.getElementById('filter-panel');
      filterPanel.style.display = (filterPanel.style.display === 'none' || filterPanel.style.display === '') ? 'block' : 'none';
      //console.log('Filter panel toggled to', filterPanel.style.display, 'at', new Date().toISOString());
    });
  
  window.allMarkers = [];

  const markerCache = new Map(); // voterId → marker
  // Global cache object
  const markerApartmentCache = {}; // Object

  let AdvancedMarkerElement; // 10-05-25 Streamlining creation of markers.

  // Ensure COUNTY_CONFIG is set BEFORE reading activeFips
  window.COUNTY_CONFIG = window.COUNTY_CONFIG || <?php echo json_encode($countyConfig ?? ['fips' => '19191']); ?>;

  const COUNTY_OPTIONS = {
    // Winneshiek County (19191)
    "19191": {
      townships: [
        'none', 'all', 'Bloomfield', 'Bluffton', 'Burr Oak', 'Calmar', 'Canoe',
        'Decorah', 'Frankville', 'Fremont', 'Glenwood', 'Hesper', 'Highland',
        'Jackson', 'Lincoln', 'Madison', 'Military', 'Orleans', 'Pleasant',
        'Springfield', 'Sumner', 'Washington'
      ],
      precincts: ['none', 'all', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'],
      wards: ['none', 'all', 'DE1', 'DE2', 'DE3', 'DE4', 'DE5'],
      supervisors: ['none', '1', '2', '3', '4', '5'],
    },
    // Howard County (19089) — update values below to match your SQL output
    "19089": {
      townships: [
        'none', 'all', 'Afton', 'Albion', 'Chester', 'Forest City', 'Howard',
        'Howard Center', 'Jamestown', 'New Oregon', 'Oak Dale', 'Paris',
        'Saratoga', 'Vernon Springs'
      ],
      precincts: ['none', 'all', '1', '2', '3', '4', '5', '6', '7', '8','9'],
      wards: ['none', 'all', 'CR1', 'CR2', 'CR3'], // or ['none', 'all', '1', '2', '3'] — match your voter/filter column
      supervisors: ['none', '1', '2', '3'],
    },
  };

  const activeFips = window.COUNTY_CONFIG?.fips || "19191";
  const activeCountyOptions = COUNTY_OPTIONS[activeFips] || COUNTY_OPTIONS["19191"];

  const townshipOptions   = activeCountyOptions.townships;
  const precinctOptions   = activeCountyOptions.precincts;
  const wardOptions       = activeCountyOptions.wards;
  const supervisorOptions = activeCountyOptions.supervisors;

  let map;

  let visibleParties = new Set();
  let selectedParties = new Set();
  let isDrawing = false;
  let startLatLng = null;
  let rectangleOverlay = null;

  let drawnPolygons = [];
  let drawnPolygonMarkers = [];
  let currentViewType = null; // track the last drawn type

  let lastViewKey = null;
  let lastNeighborhoodOnly = null;

  //const neighborhoodInfoWindow = new google.maps.InfoWindow();
  // CHANGE THIS: Just declare the variable here without assigning the Google instance yet
  let neighborhoodInfoWindow;

  let currentlyEditingPolygon = null;  // Stores the actual Google Polygon object being edited
  let originalPolygonPaths = null;     // Backs up the coordinates in case the user wants to hit "Cancel"

  // Dropdown population function
  function populateAreaOptions(view) {
    const areaSelector = document.getElementById('areaSelector');
    areaSelector.innerHTML = '';

    let options = [];
    switch (view) {
      case 'township':
        options = townshipOptions;
        break;
      case 'precinct':
        options = precinctOptions;
        break;
      case 'ward':
        options = wardOptions;
        break;
      case 'supervisor':
        options = supervisorOptions;
        break;
      default:
        console.warn(`Unknown view: ${view}`);
        return;
    }
    
    options.forEach(area => {
      const opt = document.createElement('option');
      opt.value = area;
      opt.textContent = area;
      areaSelector.appendChild(opt);
    });
  }

  async function handleView() {
    const currentView = document.getElementById('viewSelector').value;
    const selectedArea = document.getElementById('areaSelector').value;

    // 1. Process base markers as usual
    switch (currentView) {
      case 'township':
      case 'precinct':
      case 'ward':
      case 'supervisor':
        await loadMarkersInBounds(currentView, selectedArea);
        break;   
      default:
        console.warn("Unknown view:", currentView);
        return;
    }

    // 2. Build our requested layers array dynamically
    const requestedLayers = [currentView];
    
    const neighborhoodsChecked = document.getElementById("filter-neighborhoods").checked;
    if (neighborhoodsChecked) {
      requestedLayers.push("neighborhoods");
    }

    // 3. Request drawPolygons to evaluate the entire collection of layers
    // Passing the checkbox state to shouldRedraw guarantees changes re-trigger the draw loop
    if (shouldRedraw(requestedLayers, neighborhoodsChecked)) {
      // If you implemented the sequential async/await drawPolygons loop we discussed earlier, 
      // remember to add the await keyword here: await drawPolygons(requestedLayers);
      drawPolygons(requestedLayers);
    }
  }

  function shouldRedraw(viewTypes, neighborhoodsOnly) {
  const viewKey = (Array.isArray(viewTypes) ? viewTypes : [viewTypes])
    .slice()
    .sort()
    .join(",");

  const changed =
    viewKey !== lastViewKey ||
    neighborhoodsOnly !== lastNeighborhoodOnly;

  if (changed) {
    lastViewKey = viewKey;
    lastNeighborhoodOnly = neighborhoodsOnly;
  }

  return changed;
  }

// Helper: Compute label position ONCE per GeoJSON feature (override coords or largest exterior ring)
  function getFeatureLabelPosition(geom, properties) {
    const hasOverride =
      properties?.override_lat != null &&
      properties?.override_lng != null;

    if (hasOverride) {
      return {
        lat: Number(properties.override_lat),
        lng: Number(properties.override_lng),
      };
    }

    // Grab only exterior rings (index 0 of each polygon) so interior holes are excluded
    const exteriorRings =
      geom.type === "MultiPolygon"
        ? geom.coordinates.map((polyCoords) => polyCoords[0])
        : [geom.coordinates[0]];

    // Choose the exterior ring with the most points so tiny sliver parts don't get the label
    let largestRing = exteriorRings[0] || [];
    for (const ring of exteriorRings) {
      if (Array.isArray(ring) && ring.length > largestRing.length) {
        largestRing = ring;
      }
    }

    const largestPath = largestRing.map((coord) => ({
      lat: coord[1],
      lng: coord[0],
    }));

    return getPolygonCentroid(largestPath);
  }

  // Draw ONE boundary layer without clearing anything
  function drawBoundaryLayer(layerType, style) {

    // 12-15-26 Adding Howard County support via dynamic COUNTY_CONFIG global variable
    const countyFips = window.COUNTY_CONFIG?.fips || "19191";
    const params = new URLSearchParams({
      type: layerType,
      county_fips: countyFips,
    });
    
    // CRITICAL FIX: Ensure the entire promise chain is returned so Promise.all can track it.
    return fetch(`get_boundaries.php?${params.toString()}`)
      .then((response) => {
        if (!response.ok) {
          throw new Error(`Network response was not ok (Status: ${response.status})`);
        }
        return response.json();
      })
      .then((geojson) => {
        // SAFETY CHECK: Handle cases where backend yields null or unexpected payload structures
        if (!geojson || !geojson.features) {
          console.warn(`Warning: No features found in payload for layer type: ${layerType}`);
          return;
        }

        geojson.features.forEach((feature) => {
          const geom = feature.geometry;
          if (!geom || !geom.coordinates) return;

          let rings = [];
          
          // CRITICAL FIX: Robust GeoJSON Geometry parsing
          if (geom.type === "Polygon") {
            rings = geom.coordinates;
          } else if (geom.type === "MultiPolygon") {
            geom.coordinates.forEach((polygonCoordinates) => {
              rings = rings.concat(polygonCoordinates);
            });
          }

          // 1. Draw all polygons/rings for this feature (NO marker creation inside here)
          rings.forEach((ring) => {
            if (!Array.isArray(ring) || ring.length === 0) return;

            const path = ring.map((coord) => ({ lat: coord[1], lng: coord[0] }));

            const polygon = new google.maps.Polygon({
              paths: path,
              strokeColor: style.strokeColor,
              strokeOpacity: 0.8,
              strokeWeight: 2,
              fillColor: style.fillColor,
              fillOpacity: layerType === "ward" ? 0.22 : 0.35,
              clickable: true,

              // Force neighborhoods to sit on top of all other boundary layers
              zIndex: layerType === "neighborhoods" ? 10 : 1,              
              
              // Inject custom data properties directly onto the polygon object
              dbId: feature.properties?.id ?? null,
              neighborhoodName: feature.properties?.name ?? "Unnamed entity",
              layerType: layerType
            });

            if (layerType === "neighborhoods") {
              google.maps.event.addListener(polygon, 'click', function(event) {
                if (event.latLng) {
                  showNeighborhoodPopup(this, event.latLng);
                }
              });
            }

            polygon.setMap(map);
            drawnPolygons.push(polygon);
          });

          // 2. Create ONE label marker per feature (OUTSIDE rings.forEach)
          const position = getFeatureLabelPosition(geom, feature.properties);

          const labelDiv = document.createElement("div");
          labelDiv.className = "township-label";
          labelDiv.textContent = feature.properties?.name ?? "Unnamed entity";

          console.log("Boundary label created:", labelDiv.textContent, "at", position, "type:", layerType);

          const marker = new google.maps.marker.AdvancedMarkerElement({
            position,
            map,
            content: labelDiv,
            collisionBehavior: google.maps.CollisionBehavior.REQUIRED,
          });

          drawnPolygonMarkers.push(marker);
        });
      })
      .catch((error) => {
        console.error(`Error loading ${layerType} boundaries:`, error);
      });
  } // end of drawBoundaryLayer

  // Note: This helps get rid of the extra Cresco Ward 3's. Something to do with part_count in ward_boundaries.
  function getFeatureLabelPosition(geometry, properties) {
    if (properties && properties.override_lat && properties.override_lng) {
      return {
        lat: Number(properties.override_lat),
        lng: Number(properties.override_lng),
      };
    }

    // GeoJSON Polygon: coordinates = [ ring0, ring1, ... ] -> exterior ring is coordinates[0]
    // GeoJSON MultiPolygon: coordinates = [ poly0, poly1, ... ] -> exterior rings are poly[0]
    const exteriorRings =
      geometry.type === "MultiPolygon"
        ? geometry.coordinates.map((polyCoords) => polyCoords[0])
        : [geometry.coordinates[0]];

    // Pick the ring with the most vertices so tiny sliver parts don't steal the label
    let mainRing = exteriorRings[0] || [];
    for (const ring of exteriorRings) {
      if (ring.length > mainRing.length) {
        mainRing = ring;
      }
    }

    let sumLat = 0;
    let sumLng = 0;
    const count = mainRing.length || 1;

    // GeoJSON coordinates are [lng, lat]
    for (const [lng, lat] of mainRing) {
      sumLat += lat;
      sumLng += lng;
    }

    return { lat: sumLat / count, lng: sumLng / count };
  }  // end of getFeatureLabelPosition

  //// Global InfoWindow instance (ensure this is out in your global scope)
  //const neighborhoodInfoWindow = new google.maps.InfoWindow();

  function showNeighborhoodPopup(polygon, clickLatLng) {
    const contentString = `
      <div style="padding: 10px; font-family: Arial, sans-serif; min-width: 150px;">
        <h3 style="margin: 0 0 5px 0; color: #008000; font-size: 16px;">Neighborhood Info</h3>
        <p style="margin: 5px 0; font-size: 13px;"><strong>Neighbor ID:</strong> ${polygon.dbId}</p>
        <p style="margin: 5px 0; font-size: 13px;"><strong>Name/Number:</strong> ${polygon.neighborhoodName}</p>
        <hr style="border: 0; border-top: 1px solid #ccc; margin: 10px 0;">
        <button onclick="activateEditModeByDbId(${polygon.dbId})" style="background: #FF8C00; color: white; border: 0; padding: 6px 10px; cursor: pointer; border-radius: 3px; width: 100%; font-weight: bold;">
          Modify Shape
        </button>
      </div>
    `;

    neighborhoodInfoWindow.setContent(contentString);
    neighborhoodInfoWindow.setPosition(clickLatLng);
    neighborhoodInfoWindow.open(map);
  }

  function activateEditModeByDbId(dbId) {
    if (neighborhoodInfoWindow) neighborhoodInfoWindow.close();

    // Debugger log: Let's see exactly what's inside your tracking array
    console.log("Searching for DB ID:", dbId, "Type:", typeof dbId);
    console.log("Available polygons in memory:", drawnPolygons.map(p => ({ id: p.dbId, type: typeof p.dbId, layer: p.layerType })));

    // FIX: Use loose comparison (==) instead of strict (===) to bypass string vs number mismatches
    const polygonToEdit = drawnPolygons.find(poly => poly.dbId == dbId && poly.layerType === "neighborhoods");

    if (!polygonToEdit) {
      alert(`Error: Could not find neighborhood layer with ID ${dbId} on the map.`);
      return;
    }

    currentlyEditingPolygon = polygonToEdit;
    
    originalPolygonPaths = polygonToEdit.getPath().getArray().map(latLng => ({
      lat: latLng.lat(),
      lng: latLng.lng()
    }));

    polygonToEdit.setOptions({
      editable: true,       
      draggable: true,      
      strokeColor: "#FF8C00", 
      strokeWeight: 4,      
      fillOpacity: 0.5      
    });

    showEditControlPanel(polygonToEdit.neighborhoodName);
  }

  function showEditControlPanel(name) {
    document.getElementById("edit-panel-title").innerText = `Modifying Turf: ${name}`;
    document.getElementById("neighborhood-edit-panel").style.display = "block";
  }

  function hideEditControlPanel() {
    document.getElementById("neighborhood-edit-panel").style.display = "none";
  }

  // Function to handle resetting a polygon back to standard style rules
  function resetEditingState() {
    if (currentlyEditingPolygon) {
      currentlyEditingPolygon.setOptions({
        editable: false,
        draggable: false,
        strokeColor: "#008000", // Reset back to neighborhood green
        strokeWeight: 2,
        fillOpacity: 0.35
      });
    }
    currentlyEditingPolygon = null;
    originalPolygonPaths = null;
    hideEditControlPanel();
  }

  function cancelPolygonChanges() {
    if (currentlyEditingPolygon && originalPolygonPaths) {
      // Revert the visual shape back to its original coordinate points
      currentlyEditingPolygon.setPath(originalPolygonPaths);
    }
    resetEditingState();
  }
  
  function savePolygonChanges() {
    if (!currentlyEditingPolygon) {
      alert("No polygon is currently being edited.");
      return;
    }

    const neighborhoodId = currentlyEditingPolygon.dbId;
    const neighborhoodName = currentlyEditingPolygon.neighborhoodName;
    
    // 1. Extract the live coordinates from the edited polygon path
    const path = currentlyEditingPolygon.getPath();
    const coordinateArray = [];

    path.forEach((latLng) => {
      // PostGIS maps expect [Longitude, Latitude] order
      coordinateArray.push([latLng.lng(), latLng.lat()]);
    });

    // 2. Critical Step: OGC standards state a polygon loop MUST close on itself.
    // We append the first coordinate point to the end of the array to close the shape.
    if (coordinateArray.length > 0) {
      coordinateArray.push(coordinateArray[0]);
    }

    // 3. Send the data to your PHP script via fetch POST
    fetch('save_neighborhood_geometry.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify({
        id: neighborhoodId,
        coordinates: coordinateArray
      })
    })
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        alert(`Success: Turf layout for "${neighborhoodName}" has been permanently updated!`);
        
        // Lock the polygon shape and reset styles back to normal view mode
        resetEditingState();
      } else {
        alert("Error saving polygon: " + (data.error || "Unknown backend error"));
      }
    })
    .catch(error => {
      console.error("AJAX Error updating geometry:", error);
      alert("Failed to communicate with database backend.");
    });
  }  

  // Change the function to an 'async' function so we can use 'await'
  async function drawPolygons(viewTypes) {
    const types = Array.isArray(viewTypes) ? viewTypes : [viewTypes];
    const validTypes = ["township", "precinct", "supervisor", "ward", "neighborhoods"];
    const filtered = types.filter((t) => validTypes.includes(t));

    if (filtered.length === 0) return;

    const newKey = filtered.slice().sort().join(",");

    if (newKey !== currentViewType) {
      drawnPolygons.forEach((polygon) => polygon.setMap(null));
      drawnPolygons = [];

      drawnPolygonMarkers.forEach((marker) => (marker.map = null));
      drawnPolygonMarkers = [];
    }

    const viewStyles = {
      township:      { strokeColor: "#0000FF", fillColor: "#0000FF" },
      precinct:      { strokeColor: "#FF0000", fillColor: "#FF0000" },
      supervisor:    { strokeColor: "#800080", fillColor: "#800080" },
      ward:          { strokeColor: "#FF8C00", fillColor: "#FF8C00" },
      neighborhoods: { strokeColor: "#008000", fillColor: "#008000" },
    };

    // --- FORCE SEQUENTIAL EXECUTION ---
    // A standard 'for...of' loop respects 'await', forcing JavaScript 
    // to pause until the current layer is fully downloaded and rendered.
    for (const type of filtered) {
      try {
        console.log(`Starting fetch for: ${type}`);
        // The code completely pauses here until drawBoundaryLayer resolves
        await drawBoundaryLayer(type, viewStyles[type]); 
        console.log(`Finished drawing layer: ${type}`);
      } catch (err) {
        console.error(`Sequential render failed for layer ${type}:`, err);
      }
    }

    // Only set the state tracking key after the entire loop finishes sequentially
    currentViewType = newKey;
    console.log(`All layers for [${newKey}] successfully drawn in sequence.`);
  } // end of drawPolygons

  function getPolygonCentroid(path) {
    let lat = 0, lng = 0;
    path.forEach(function(coord) {
      lat += coord.lat();
      lng += coord.lng();
    });
    return { lat: lat / path.length, lng: lng / path.length };
  }

/**
   * Builds a CSS conic-gradient string representing party proportions for a building cluster.
   *
   * @param {Array} records - Array of resident/unit records in the building.
   * @returns {string} CSS background value (e.g., "conic-gradient(#2563eb 0% 50%, #facc15 50% 100%)").
   */
  function buildClusterPieGradient(records) {
    if (!records || records.length === 0) {
      return '#FFFF00';
    }

    // Match these colors to your existing getPartyColor() legend palette
    const PARTY_COLORS = {
      DEM: '#2563eb',             // Blue
      REP: '#dc2626',             // Red
      NP: '#16a34a',              // Green (No Party)
      OTH: '#9333ea',             // Purple (Other)
      'NOT REGISTERED': '#facc15' // Yellow (Unregistered unit)
    };

    const ORDERED_PARTIES = ['DEM', 'REP', 'NP', 'OTH', 'NOT REGISTERED'];

    const counts = {};
    for (const r of records) {
      const p = String(r.party || 'NOT REGISTERED').trim().toUpperCase();
      counts[p] = (counts[p] || 0) + 1;
    }

    const total = records.length;
    let currentPct = 0;
    const stops = [];

    for (const party of ORDERED_PARTIES) {
      const count = counts[party] || 0;
      if (count === 0) continue;

      const slicePct = (count / total) * 100;
      const nextPct = currentPct + slicePct;
      const color = PARTY_COLORS[party] || '#9ca3af';

      stops.push(`${color} ${currentPct.toFixed(2)}% ${nextPct.toFixed(2)}%`);
      currentPct = nextPct;
    }

    return stops.length > 0 ? `conic-gradient(${stops.join(', ')})` : '#FFFF00';
  }

  async function loadMarkersInBounds(view, area) {
    showLoadingMessage();

    const bounds = map.getBounds();
    const ne = bounds.getNorthEast();
    const sw = bounds.getSouthWest();

    // Build geographic query string parameter based on active view
    let areaParam = '';
    switch (view) {
      case 'township':
        areaParam = `townships=${encodeURIComponent(area)}`;
        break;
      case 'precinct':
        areaParam = `precincts=${encodeURIComponent(area)}`;
        break;
      case 'ward':
        areaParam = `wards=${encodeURIComponent(area)}`;
        break;
      case 'supervisor':
        areaParam = `supervisors=${encodeURIComponent(area)}`;
        break;
    }

    // Shared InfoWindow instance reused across marker clicks
    const infoWindow = new google.maps.InfoWindow({
      content: '<div style="max-height: 200px; overflow-y: auto;"></div>'
    });

    // Fetch all party categories so client-side filter toggles work without re-fetching
    const allPartiesParam = 'parties[]=DEM&parties[]=REP&parties[]=NP&parties[]=OTH&parties[]=NOT%20REGISTERED';
    const url = `get_markers.php?north=${ne.lat()}&south=${sw.lat()}&east=${ne.lng()}&west=${sw.lng()}&${allPartiesParam}&${areaParam}`;

    try {
      const response = await fetch(url);
      const data = await response.json();

      if (!data.markers) {
        hideLoadingMessage();
        return;
      }

      // 1. Group all markers (registered voters + unregistered units) sharing exact coordinates
      const positionGroups = {};
      for (const markerData of data.markers) {
        const positionKey = `${markerData.latitude},${markerData.longitude}`;
        if (!positionGroups[positionKey]) {
          positionGroups[positionKey] = [];
        }
        positionGroups[positionKey].push(markerData);
      }

      // 2. Process each co-located building/household group
      for (const [positionKey, group] of Object.entries(positionGroups)) {
        // Sort alphabetically by last name (unregistered units with empty last_name sort to the top)
        group.sort((a, b) => (a.last_name || '').localeCompare(b.last_name || ''));

        const voterIdArray = [];
        const voterAptArray = [];
        const voterPartyArray = [];

        for (const m of group) {
          voterIdArray.push(m.voterid);
          voterAptArray.push(m.apartment);
          voterPartyArray.push(m.party);
        }

        const primaryRecord = group[0];
        const address = primaryRecord?.address || 'Unknown address';

        // Count registered voters separately from unoccupied complex_units for the circle badge
        const registeredCount = group.filter(
          m => String(m.party || '').trim().toUpperCase() !== 'NOT REGISTERED'
        ).length;
        const labelText = `${registeredCount} voters\n`;

        // Build multi-line tooltip summary for individual/household pins
        const namesList = group
          .map(m => {
            if (m.party === 'NOT REGISTERED') {
              const formattedValue = Number(m.assessed_value).toLocaleString('en-US', {
                minimumFractionDigits: 0,
                maximumFractionDigits: 0
              });
              return `(Not registered) ${m.apartment} — Assessed Value: $${formattedValue}`;
            }
            return `${m.first_name} ${m.last_name} ${m.apartment} (${m.party})`;
          })
          .join('\r\n');

        // Detect whether this coordinate represents an apartment/multi-unit complex
        const isApartmentGroup = group.some(
          m => (m.unit_id !== null && m.unit_id !== undefined) || (m.apartment && m.apartment.trim() !== '')
        );

        // =========================================================================
        // BRANCH A: PIE-CHART CLUSTER (All apartment complexes OR groups > 10)
        // =========================================================================
        if (isApartmentGroup || voterIdArray.length > 10) {
          // Key cache strictly by building ID / coordinates so multi-building addresses stay separate
          const buildingKey = `${primaryRecord.address_id || positionKey}`;
          const normalizedDisplayAddress = normalizeAddress(primaryRecord.address);

          if (!markerApartmentCache[buildingKey]) {
            markerApartmentCache[buildingKey] = [];
          }

          // Populate apartment cache for this specific building
          for (const item of group) {
            const aptMarkerData = {
              position: {
                lat: parseFloat(item.latitude),
                lng: parseFloat(item.longitude)
              },
              name: `${item.first_name} ${item.last_name}`.trim(),
              address: normalizedDisplayAddress,
              addressId: item.address_id,
              buildingKey: buildingKey,
              apartment: item.apartment,
              voterId: item.voterid,
              party: item.party,
              precinct: item.precinct,
              township: item.township,
              ward: item.ward,
              supervisor: item.supervisor,
              strong_voter: item.strong_voter,
              young_strong_voter: item.young_strong_voter,
              voterstatus: item.voterstatus,
              //needs_ride_to_poll: item.needs_ride_to_poll,
              //township_trustee_or_clerk: item.township_trustee_or_clerk,
              neighborhood_member_level: item.neighborhood_member_level,
              neighborhood_number: item.neighborhood_number
            };

            const records = markerApartmentCache[buildingKey];
            if (!records.some(r => r.voterId === item.voterid)) {
              records.push(aptMarkerData);
            }
          }

          // Use building-specific cache key so each building renders independently
          const clusterCacheKey = `cluster_${buildingKey}`;
          if (!markerCache.has(clusterCacheKey)) {
            const container = document.createElement('div');
            container.style.position = 'relative';
            container.style.display = 'flex';
            container.style.flexDirection = 'column';
            container.style.alignItems = 'center';
            container.title = address;

            // Proportional party pie-chart solid circle
            const circle = document.createElement('div');
            circle.className = 'cluster-pie';
            circle.style.width = '42px';
            circle.style.height = '42px';
            circle.style.borderRadius = '50%';
            circle.style.background = buildClusterPieGradient(group);
            circle.style.border = '1.5px solid #333';
            circle.style.boxSizing = 'border-box';
            circle.style.position = 'relative';

            // Center registered voter count label with a crisp white halo for contrast
            const label = document.createElement('div');
            label.className = 'marker-label';
            label.textContent = labelText;
            label.style.position = 'absolute';
            label.style.top = '50%';
            label.style.left = '50%';
            label.style.transform = 'translate(-50%, -50%)';
            label.style.fontSize = '14px';
            label.style.fontWeight = 'bold';
            label.style.color = '#000';
            label.style.textShadow = '0 0 3px #fff, 0 0 3px #fff, 0 0 3px #fff';

            circle.appendChild(label);
            container.appendChild(circle);

            // Party breakdown sub-label (e.g., "DEM: 2, REP: 1, NOT REGISTERED: 5")
            const partyCounts = group.reduce((acc, m) => {
              const party = m.party || 'UNK';
              acc[party] = (acc[party] || 0) + 1;
              return acc;
            }, {});

            const partySummary = Object.entries(partyCounts)
              .map(([party, count]) => `${party}: ${count}`)
              .join(', ');

            const partyNode = document.createElement('div');
            partyNode.className = 'party-summary';
            partyNode.textContent = partySummary;
            container.appendChild(partyNode);

            // Metadata flag used by client-side apartment filter toggles
            const apartmentNode = document.createElement('div');
            apartmentNode.className = 'marker-apartment';
            apartmentNode.dataset.isApartment = 'true';
            container.appendChild(apartmentNode);

            const marker = new AdvancedMarkerElement({
              position: {
                lat: parseFloat(primaryRecord.latitude),
                lng: parseFloat(primaryRecord.longitude)
              },
              map: map,
              content: container,
              gmpClickable: true,
              zIndex: 10
            });

            marker.address = normalizedDisplayAddress;
            marker.addressId = primaryRecord.address_id;
            marker.buildingKey = buildingKey;
            marker.party = primaryRecord.party;
            marker.voterId = primaryRecord.voterid;
            marker.data = primaryRecord;
            marker.metadata = {
              precinct: primaryRecord.precinct,
              township: primaryRecord.township,
              ward: primaryRecord.ward,
              supervisor: primaryRecord.supervisor,
              strong_voter: primaryRecord.strong_voter,
              young_strong_voter: primaryRecord.young_strong_voter,
              voterstatus: primaryRecord.voterstatus,
              //needs_ride_to_poll: primaryRecord.needs_ride_to_poll,
              //township_trustee_or_clerk: primaryRecord.township_trustee_or_clerk,
              neighborhood_member_level: primaryRecord.neighborhood_member_level,
              neighborhood_number: primaryRecord.neighborhood_number
            };

            attachClusteredMarkerClick(
              marker,
              voterIdArray,
              voterPartyArray,
              address,
              voterAptArray,
              map,
              infoWindow,
              activeFilters
            );

            markerCache.set(clusterCacheKey, marker);
            window.allMarkers.push(marker);
          }

        // =========================================================================
        // BRANCH B: INDIVIDUAL / HOUSEHOLD PINS (Diagonally offset SVG pins)
        // =========================================================================
        } else {
          group.forEach((item, index) => {
            if (markerCache.has(item.voterid)) {
              return;
            }

            const baseSize = 24;
            const sizeReduction = -4;
            const minSize = 12;
            const markerSize = Math.max(baseSize - index * sizeReduction, minSize);
            const offset = index * 3;
            const fillColor = getPartyColor(item.party, item.voterstatus, item.has_property_owner);

            const markerElement = document.createElement('div');
            markerElement.className = 'custom-marker';
            markerElement.dataset.party = item.party;
            markerElement.dataset.township = item.township;
            markerElement.title = `${address}\r\n${namesList}`;
            markerElement.innerHTML = `
              <svg viewBox="0 0 24 24"
                  width="${markerSize}"
                  height="${markerSize}"
                  style="margin-left: ${offset}px; margin-top: ${-offset}px;">
                <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z"
                      fill="${fillColor}"
                      stroke="black"
                      stroke-width="1"/>
              </svg>
            `;

            const marker = new AdvancedMarkerElement({
              position: {
                lat: parseFloat(item.latitude),
                lng: parseFloat(item.longitude)
              },
              map: map,
              content: markerElement,
              gmpClickable: true,
              zIndex: 1000 - index
            });

            // Highlight unregistered single-family parcels with $0 assessed value
            if (
              item.party === 'NOT REGISTERED' &&
              Number(item.assessed_value) === 0 &&
              (!item.apartment || item.apartment === '')
            ) {
              makeMarkerFlash(marker);
            }

            marker.data = item;
            marker.metadata = {
              party: item.party,
              precinct: item.precinct,
              township: item.township,
              ward: item.ward,
              supervisor: item.supervisor,
              strong_voter: item.strong_voter,
              young_strong_voter: item.young_strong_voter,
              voterstatus: item.voterstatus,
              //needs_ride_to_poll: item.needs_ride_to_poll,
              //township_trustee_or_clerk: item.township_trustee_or_clerk,
              neighborhood_member_level: item.neighborhood_member_level,
              neighborhood_number: item.neighborhood_number
            };

            attachClusteredMarkerClick(
              marker,
              voterIdArray,
              voterPartyArray,
              address,
              voterAptArray,
              map,
              infoWindow,
              activeFilters
            );

            markerCache.set(item.voterid, marker);
            window.allMarkers.push(marker);
          });
        }
      }
    } catch (error) {
      console.error('Error in loadMarkersInBounds fetch:', error);
    } finally {
      hideLoadingMessage();
    }
  } // end of loadMarkersInBounds

  const ENABLE_MARKER_CLICK = true;

  function attachClusteredMarkerClick(marker, voterIdArray, voterPartyArray, address, voterAptArray, map, infoWindow, activeFilters) {
    const isPgTrue = val => val === true || String(val).trim().toLowerCase() === 't';

    marker.addListener('click', () => {
      if (!ENABLE_MARKER_CLICK) return;

      // Always read the live filter set at click time
      const currentFilters = window.activeFilters || activeFilters || new Set();

      const nmlRequired = currentFilters.has('NeighborhoodMember');
      //const trusteeClerkRequired = currentFilters.has('TrusteeClerk');
      const strongVoterRequired = currentFilters.has('StrongVoter');
      const youngStrongVoterRequired = currentFilters.has('YoungStrongVoter');
      const inactiveRequired = currentFilters.has('Inactive');
      //const needsRideRequired = currentFilters.has('NeedsRide');
      const neighborhoodNumberRequired = currentFilters.has('Neighborhood_Number_Only');

      const fetchPromises = voterIdArray.map((id, index) => {
        const aptInfo = voterAptArray[index] || '';
        const party = (voterPartyArray[index] || '').trim();

        // Skip database lookup for unregistered addresses and unoccupied complex_units
        if (party.toUpperCase() === 'NOT REGISTERED') {
          const cachedRecord = (markerApartmentCache[marker.buildingKey] || []).find(
            r => String(r.voterId) === String(id)
          );
          return Promise.resolve({
            first_name: 'Not Registered',
            last_name: '',
            apt_info: aptInfo,
            party: 'NOT REGISTERED',
            neighborhood_number: cachedRecord?.neighborhood_number ?? 0
          });
        }

        return fetch(`/get_voter_details.php?regn_num=${encodeURIComponent(id)}`)
          .then(res => res.json())
          .then(voter => ({ ...voter, apt_info: aptInfo }));
      });

      Promise.all(fetchPromises)
        .then(voterDetailsArray => {
          // Apply the exact same filter rules as updateMarkerVisibility() so the InfoWindow matches the pie chart
          const filteredVoters = voterDetailsArray.filter(voter => {
            const normalizedParty = String(voter.party || '').trim();
            const isUnregistered = normalizedParty.toUpperCase() === 'NOT REGISTERED';

            if (!currentFilters.has(normalizedParty)) return false;

            // Unoccupied doors have no voter attributes; hide them when voter-only filters are active
            if (isUnregistered) {
              return (
                !nmlRequired &&
                //!trusteeClerkRequired &&
                !strongVoterRequired &&
                !youngStrongVoterRequired &&
                !inactiveRequired &&
                //!needsRideRequired &&
                (!neighborhoodNumberRequired || Number(voter.neighborhood_number) > 0)
              );
            }

            if (nmlRequired && !(Number(voter.neighborhood_member_level) >= 1)) return false;
            //if (trusteeClerkRequired && !isPgTrue(voter.township_trustee_or_clerk)) return false;
            if (strongVoterRequired && !isPgTrue(voter.strong_voter)) return false;
            if (youngStrongVoterRequired && !isPgTrue(voter.young_strong_voter)) return false;
            if (inactiveRequired && String(voter.voterstatus || '').trim().toLowerCase() !== 'inactive') return false;
            //if (needsRideRequired && !isPgTrue(voter.needs_ride_to_poll)) return false;
            if (neighborhoodNumberRequired && !(Number(voter.neighborhood_number) > 0)) return false;

            return true;
          });

          const voterBlocks = filteredVoters
            .map(voter => {
              if (String(voter.party || '').trim().toUpperCase() === 'NOT REGISTERED') {
                return `
                  <div style="margin-bottom: 8px;">
                    <strong>Not Registered${voter.apt_info}</strong>
                  </div>
                `;
              }

              const age = voter.birthdate ? calculateAge(voter.birthdate) : 'Unknown';
              const history = voter.general_election_history || 'None';
              const strong = isPgTrue(voter.strong_voter) ? 'Yes' : 'No';
              const youngStrong = isPgTrue(voter.young_strong_voter) ? 'Yes' : 'No';
              //const needsRide = isPgTrue(voter.needs_ride_to_poll) ? 'Yes' : 'No';
              //const trusteeClerk = isPgTrue(voter.township_trustee_or_clerk) ? 'Yes' : 'No';
              const neighborhoodMember = Number(voter.neighborhood_member_level) > 0 ? 'Yes' : 'No';
              const neighborhoodNumber = voter.neighborhood_number ? `#${voter.neighborhood_number}` : 'N/A';

              return `
                <div style="margin-bottom: 8px;">
                  <strong>${voter.first_name} ${voter.last_name}${voter.apt_info}</strong><br>
                  Party: ${voter.party}<br>
                  Status: ${voter.voterstatus}<br>
                  Age: ${age}<br>
                  History: ${history}<br>
                  Strong Voter: ${strong}<br>
                  Young Strong Voter: ${youngStrong}<br>
                  Neighborhood Member: ${neighborhoodMember}<br>
                  Neighborhood Number: ${neighborhoodNumber}
                </div>
              `;
            })
            .join('<hr>');

          const htmlContent = `
            <div style="max-width: 300px; max-height: 350px; overflow-y: auto; font-size: 12px;">
              <strong>${address}</strong><br><br>
              ${voterBlocks || '<em>No voters match selected filters.</em>'}
            </div>
          `;

          infoWindow.setContent(htmlContent);
          infoWindow.open(map, marker);
        })
        .catch(err => {
          console.error('Error fetching voter details:', err);
          infoWindow.setContent('<div>Error loading voter details.</div>');
          infoWindow.open(map, marker);
        });
    });
  } // end of attachClusteredMarkerClick

  function calculateAge(birthdateStr) {
    if (!birthdateStr) return '';

    // Handle "YYYY-MM-DD" (from PostgreSQL date) in local time to avoid UTC off-by-one bug
    const parts = String(birthdateStr).split('-');
    let birthdate;

    if (parts.length === 3) {
      birthdate = new Date(
        Number(parts[0]),
        Number(parts[1]) - 1, // JS months are 0-indexed
        Number(parts[2])
      );
    } else {
      birthdate = new Date(birthdateStr);
    }

    if (isNaN(birthdate.getTime())) return '';

    const today = new Date();
    let age = today.getFullYear() - birthdate.getFullYear();
    const monthDiff = today.getMonth() - birthdate.getMonth();
    const dayDiff = today.getDate() - birthdate.getDate();

    if (monthDiff < 0 || (monthDiff === 0 && dayDiff < 0)) {
      age--;
    }

    return age;
  }

  function getPartyColor(party,voterstatus,has_property_owner) {
    //console.log('getPartyColor called with:', { party, voterstatus, has_property_owner }); // 12-01-26
    // 12-01-26: Add logic to color NOT REGISTERED with property owner differently
    if (party === 'NOT REGISTERED' && has_property_owner) {
        return '#FF69B4'; // Pink
    }

    switch(party) {
      case 'OTH': return '#008000';
      case 'NP': return '#D8BFD8';
      case 'REP': return '#d32f2f';
      case 'DEM': return '#1e90ff';
      case 'NOT REGISTERED': return '#FFFF00';
      default: return '#000000';
    }
  }

  function makeMarkerFlash(marker) {
    let visible = true;
    return setInterval(() => {
      visible = !visible;
      marker.element.style.opacity = visible ? '1' : '0.2';
    }, 500);
  }

  async function initMap() {
    const cfg = window.COUNTY_CONFIG || {};

    // Default center and zoom per county (falls back to Winneshiek County)
    const defaultCenter = cfg.center || { lat: 43.2844, lng: -91.8237 };
    const defaultZoom = typeof cfg.zoom === "number" ? cfg.zoom : 11.3;
    const mapId = cfg.mapId || "d2dc915212929407d8b8bd36";

    // County-scoped localStorage keys so counties do not overwrite each other
    const countyPrefix = cfg.slug ? `${cfg.slug}_` : "";
    const zoomKey = `${countyPrefix}mapZoom`;
    const boundsKey = `${countyPrefix}mapBounds`;

    // Restore saved state
    const savedZoom = localStorage.getItem(zoomKey);
    const savedBounds = localStorage.getItem(boundsKey);

    // Import libraries
    const { Map } = await google.maps.importLibrary("maps");
    const { AdvancedMarkerElement: AME } = await google.maps.importLibrary("marker");
    const { DrawingManager } = await google.maps.importLibrary("drawing");

    AdvancedMarkerElement = AME; // expose globally if needed

    // Create the map instance
    map = new Map(document.getElementById("map"), {
      zoom: savedZoom ? parseFloat(savedZoom) : defaultZoom,
      center: defaultCenter,
      mapId: mapId,
    });

    // 2. NOW it is safe to assign the InfoWindow because google is defined!
    neighborhoodInfoWindow = new google.maps.InfoWindow();

    // Restore bounds if saved
    if (savedBounds) {
      const boundsObj = JSON.parse(savedBounds);
      const bounds = new google.maps.LatLngBounds(boundsObj.southwest, boundsObj.northeast);
      map.fitBounds(bounds);
    }

    // Persist zoom changes
    map.addListener("zoom_changed", () => {
      localStorage.setItem(zoomKey, map.getZoom());
    });

    // Filters and idle logic
    initFilters();
    map.addListener("idle", () => {
      handleViewAndUpdate();
      removeOutOfBoundsAdvancedMarkers(map, window.allMarkers);
      addInBoundsAdvancedMarkers(map, markerCache, window.allMarkers);

      const bounds = map.getBounds();
      if (bounds) {
        const boundsObj = {
          northeast: bounds.getNorthEast().toJSON(),
          southwest: bounds.getSouthWest().toJSON(),
        };
        localStorage.setItem(boundsKey, JSON.stringify(boundsObj));
        localStorage.setItem(zoomKey, map.getZoom());
      }
    });

    // Drawing button logic
    const drawBtn = document.getElementById("drawRectangleBtn");
    const tooltip = document.getElementById("drawTooltip");

    drawBtn.addEventListener("click", () => {
      isDrawing = !isDrawing;

      if (isDrawing) {
        // Start turf
        startLatLng = null;
        rectangleOverlay = null;   // <-- Add this 04-25-26 16-19
        map.setOptions({ draggable: false });
        tooltip.style.display = "block";
        drawBtn.textContent = "Cancel Drawing";
      } else {
        // Stop drawing
        map.setOptions({ draggable: true });
        tooltip.style.display = "none";
        drawBtn.textContent = "Start Turf";
        startLatLng = null;

        if (rectangleOverlay) {
          window.rectangleOverlay.setMap(null);
          window.rectangleOverlay = null;
        }
      }
    });

    // Mouse events
    map.addListener("mousedown", (e) => {
      //console.log("Map mousedown at", e.latLng.toUrlValue());
      if (!isDrawing) return;
      startLatLng = e.latLng;
    });

    map.addListener("mousemove", (e) => {
      //console.log("Map mousemove at", e.latLng.toUrlValue(), isDrawing);
      if (!isDrawing || !startLatLng) return;
      //console.log("Drawing rectangle from", startLatLng.toUrlValue(), "to", e.latLng.toUrlValue());
      const bounds = new google.maps.LatLngBounds();
      bounds.extend(startLatLng);
      bounds.extend(e.latLng);

      if (rectangleOverlay) {
        rectangleOverlay.setBounds(bounds);
      } else {
        rectangleOverlay = new google.maps.Rectangle({
          bounds,
          map,
          clickable: false,
          strokeColor: "#FF0000",
          strokeWeight: 2,
          fillOpacity: 0.1,
        });
      }
    });

    map.addListener("mouseup", () => {
      //console.log("Map mouseup");
      if (!isDrawing) return;
      isDrawing = false;
      map.setOptions({ draggable: true });
      tooltip.style.display = "none";

      if (rectangleOverlay && rectangleOverlay.getBounds) {
        const bounds = rectangleOverlay.getBounds();
        const counts = countPartiesInsideRectangle(bounds);

        //alert(
        //  `Democrats: ${counts.DEM}
        //Republicans: ${counts.REP}
        //No Party: ${counts.NP}
        //Other: ${counts.OTH}
        //Not Registered: ${counts["NOT REGISTERED"]}`
        //);

        const modal = document.getElementById("turfModal");
        const resultsDiv = document.getElementById("turfResults");

        resultsDiv.innerHTML = `
          <p><strong>Democrats:</strong> ${counts.DEM}</p>
          <p><strong>Republicans:</strong> ${counts.REP}</p>
          <p><strong>No Party:</strong> ${counts.NP}</p>
          <p><strong>Other:</strong> ${counts.OTH}</p>
          <p><strong>Not Registered:</strong> ${counts["NOT REGISTERED"]}</p>
        `;

        modal.style.display = "block";

        const ne = bounds.getNorthEast();
        const sw = bounds.getSouthWest();

        const params = new URLSearchParams({
          minLat: sw.lat(),
          maxLat: ne.lat(),
          minLng: sw.lng(),
          maxLng: ne.lng()
        });

        //// Serialize selectedParties (same thing you use in countPartiesInsideRectangle)
        //const parties = Array.from(selectedParties);
        //if (parties.length > 0) {
        //  params.set("parties", parties.join(",")); // e.g. "DEM,REP,NP"
        //}
        //
        //window.location.href = "download_turf.php?" + params.toString();

        // Do NOT delete the rectangle yet.
        // The modal buttons will handle that.
        //rectangleOverlay.setMap(null);
        //rectangleOverlay = null;
        drawBtn.textContent = "Start Drawing";
        startLatLng = null;

        // Make the rectangle available globally
        window.rectangleOverlay = rectangleOverlay;
      }
    });

    // Initialize polygons
    const initialView = cfg.defaultView || "precinct";
    window.currentViewType = initialView;
    populateAreaOptions(initialView);

    drawPolygons([initialView]);
  } //end of initMap  

  function updateVisiblePartiesFromRectangle(bounds) {
    visibleParties.clear();

    if (!Array.isArray(window.allMarkers)) {
      console.warn("allMarkers is not an array");
      return;
    }

    for (const entry of window.allMarkers) {
      if (!entry) continue;

      const { position, metadata } = entry;
      const party = metadata?.party;

      // Skip markers missing required fields
      if (!position || !party) continue;

      // ✅ Skip markers whose party is NOT selected in the UI
      if (!selectedParties.has(party)) continue;

      // ✅ Now check if the marker is inside the rectangle
      if (bounds.contains(position)) {
        visibleParties.add(party);
      }
    }

    //console.log("visibleParties inside rectangle:", [...visibleParties]);
  }

  function countPartiesInsideRectangle(bounds) {
    const counts = {
      DEM: 0,
      REP: 0,
      NP: 0,
      OTH: 0,
      "NOT REGISTERED": 0
    };

    for (const entry of window.allMarkers) {
      if (!entry) continue;

      // Skip markers not visible on the map OR hidden via CSS
      if (entry.map === null) continue;
      if (entry.element?.style?.display === "none") continue;      

      const { position, metadata } = entry;
      const party = metadata?.party;

      if (!position || !party) continue;

      // Skip if user has filtered this party out
      if (!selectedParties.has(party)) continue;

      // Check if marker is inside the rectangle
      if (bounds.contains(position)) {
        if (counts.hasOwnProperty(party)) {
          counts[party]++;
        } else {
          // Safety: unexpected party codes
          counts[party] = 1;
        }
      }
    }

    return counts;
  }

  // Add this after your map initialization
  function initFilters() {
    const filterDiv = document.getElementById('filter-panel');
    filterDiv.addEventListener('change', (e) => {
      if (e.target.type === 'checkbox') {
        const filterKey = e.target.value;
        const isChecked = e.target.checked;

      // RE-ROUTE NEIGHBORHOODS TO HANDLEVIEW:
      if (e.target.id === 'filter-neighborhoods') {
        handleView(); // Fires off the polygon drawing engine
        return; 
      }

      // Keep regular behavior for any other standard checkboxes
      if (isChecked) {
          window.activeFilters.add(filterKey);
        } else {
          window.activeFilters.delete(filterKey);
        }

        handleViewAndUpdate(); 
      }
    });

    // Event listener to switch view
    document.getElementById('viewSelector').addEventListener('change', function (e) {
      const selectedView = this.value;
      populateAreaOptions(selectedView);

      // --- NEUTRALIZATION 2: Force clean, single-layer view routing ---
      // We remove the neighborhood ternary code completely and pass 'false' to shouldRedraw.
      // This aligns perfectly with the fixes we made in handleView.
      const requestedView = selectedView;

      if (shouldRedraw(requestedView, false)) {
        drawPolygons(requestedView);
      }

      // Update global view type
      window.currentViewType = selectedView;

      // Update selected area value after repopulating options
      const areaSelector = document.getElementById('areaSelector');
      window.selectedAreaValue = areaSelector?.value || null;

      handleViewAndUpdate(); 
    });

    // Event listener to switch view
    document.getElementById('areaSelector').addEventListener('change', function (e) {
      const selectedArea = this.value;
      window.selectedAreaValue = e.target.value; // e.g., 'Franklin 1'
      handleViewAndUpdate(); 
    }); // areaSelector change event

    // Turf
    document.getElementById("downloadTurfBtn").addEventListener("click", () => {
      const ne = rectangleOverlay.getBounds().getNorthEast();
      const sw = rectangleOverlay.getBounds().getSouthWest();

      const params = new URLSearchParams({
        minLat: sw.lat(),
        maxLat: ne.lat(),
        minLng: sw.lng(),
        maxLng: ne.lng(),
        parties: Array.from(selectedParties).join(",")
      });

      window.location.href = "download_turf.php?" + params.toString();

      window.rectangleOverlay.setMap(null);
      window.rectangleOverlay = null;
      document.getElementById("turfModal").style.display = "none";      
    });

    // Close button handler
    document.querySelector("#turfModal .close").addEventListener("click", () => {
      const modal = document.getElementById("turfModal");
      modal.style.display = "none";

      if (window.rectangleOverlay) {
        window.rectangleOverlay.setMap(null);
        window.rectangleOverlay = null;
      }
    });

    document.getElementById("turfClose").onclick = () => {
      document.getElementById("turfModal").style.display = "none";
    };

    document.querySelectorAll('.party-filters input[type="checkbox"]').forEach(cb => {
      cb.addEventListener('change', () => {
        if (cb.checked) {
          selectedParties.add(cb.value);   // e.g., "DEM"
        } else {
          selectedParties.delete(cb.value);
        }
      });
    });
  } // End of initFilters

  function updateDebugOverlay() {
    // const overlay = document.getElementById('debugOverlay');
    // overlay.innerHTML = `
    //   <strong>Debug Info</strong><br>
    //   isDrawing: ${isDrawing}<br>
    //   startLatLng: ${startLatLng ? startLatLng.toUrlValue() : 'null'}<br>
    //   rectangle: ${rectangleOverlay ? 'active' : 'none'}<br>
    // `;
  }
  
  let lastFilterState = {};

  function getCurrentFilterState() {
    const checkboxes = document.querySelectorAll('#filter-panel input[type="checkbox"]');
    const state = {};
    checkboxes.forEach(cb => {
      state[cb.name || cb.id || cb.dataset.key || cb.value] = cb.checked;
    });
    return state;
  }

  function hasFilterChanged(currentState) {
    const keys = Object.keys(currentState);
    if (keys.length !== Object.keys(lastFilterState).length) return true;
    return keys.some(key => currentState[key] !== lastFilterState[key]);
  }

  function removeOutOfBoundsAdvancedMarkers(map, markersArray) {
    const bounds = map.getBounds();
    if (!bounds) return;

    let removedCount = 0;

    for (let i = markersArray.length - 1; i >= 0; i--) {
      const marker = markersArray[i];
      if (!bounds.contains(marker.position)) {
        marker.map = null; // Removes from map
        markersArray.splice(i, 1); // Removes from array
        removedCount++;
      }
    }

    //console.log(`Removed ${removedCount} out-of-bounds marker${removedCount !== 1 ? 's' : ''}.`);
  }

  function addInBoundsAdvancedMarkers(map, markerCache, activeMarkersArray) {
    const bounds = map.getBounds();
    if (!bounds) return;

    let addedCount = 0;

    for (const [voterid, marker] of markerCache.entries()) {
      const metadata = marker.metadata || {};
      const areaValue = metadata[window.currentViewType]; // e.g., metadata.township

      // Check if marker matches current view filter
      let matchesView = true;
      if (window.currentViewType && window.selectedAreaValue) {
        const selected = window.selectedAreaValue.toLowerCase().trim();
        matchesView = selected === 'all' || areaValue === window.selectedAreaValue;
      }

      // Only add marker if it's in bounds, not already active, and matches view
      if (
        bounds.contains(marker.position) &&
        !activeMarkersArray.includes(marker) &&
        matchesView
      ) {
        marker.map = map;
        activeMarkersArray.push(marker);
        addedCount++;
      }
    }

    //console.log(`Added ${addedCount} marker${addedCount !== 1 ? 's' : ''} back in bounds.`);
  }

  /**
   * Evaluates geographic area and active legend filters for every marker in window.allMarkers,
   * toggling visibility and updating dynamic voter counts on apartment cluster circles.
   */
  function updateMarkerVisibility() {
    const markers = window.allMarkers;
    if (!markers || markers.length === 0) return;

    const viewType = window.currentViewType?.trim();
    const selectedArea = window.selectedAreaValue?.trim();
    const activeFilters = window.activeFilters || new Set();

    // Helper to normalize PostgreSQL boolean strings ('t'/'f') and JS booleans
    const isPgTrue = val => val === true || String(val).trim().toLowerCase() === 't';

    // Read active attribute filter flags once outside the marker loop
    const nmlRequired = activeFilters.has('NeighborhoodMember');
    //const trusteeClerkRequired = activeFilters.has('TrusteeClerk');
    const strongVoterRequired = activeFilters.has('StrongVoter');
    const youngStrongVoterRequired = activeFilters.has('YoungStrongVoter');
    const inactiveRequired = activeFilters.has('Inactive');
    //const needsRideRequired = activeFilters.has('NeedsRide');
    const neighborhoodNumberRequired = activeFilters.has('Neighborhood_Number_Only');

    for (const marker of markers) {
      const metadata = marker.metadata || {};
      const rawParty = String(metadata.party || '').trim();

      // 1. Check geographic area filter (precinct, township, ward, supervisor, or all)
      let matchesArea = false;
      if (!selectedArea || selectedArea.toLowerCase() === 'all') {
        matchesArea = true;
      } else {
        const targetVal = String(metadata[viewType] || '').trim().toLowerCase();
        matchesArea = targetVal === selectedArea.toLowerCase();
      }

      const isApartmentMarker =
        marker.content?.querySelector('.marker-apartment')?.dataset.isApartment === 'true';

      // =========================================================================
      // BRANCH A: APARTMENT / MULTI-UNIT CLUSTER MARKER
      // =========================================================================
      if (isApartmentMarker) {
        // Look up records strictly for THIS building (not all buildings on the same street)
        const buildingKey = marker.buildingKey || String(marker.addressId || normalizeAddress(marker.address));
        const apartmentRecords = markerApartmentCache[buildingKey] || [];

        // Filter residents/units in this building that satisfy all active filters
        const matchingRecords = apartmentRecords.filter(r => {
          const residentParty = String(r.party || '').trim();
          const isUnregistered = residentParty.toUpperCase() === 'NOT REGISTERED';

          if (!activeFilters.has(residentParty)) return false;

          // Unregistered apartment doors don't have voter attributes; only keep them
          // when no voter-specific attribute filters are active
          if (isUnregistered) {
            return (
              !nmlRequired &&
              //!trusteeClerkRequired &&
              !strongVoterRequired &&
              !youngStrongVoterRequired &&
              !inactiveRequired &&
              //!needsRideRequired &&
              (!neighborhoodNumberRequired || Number(r.neighborhood_number) > 0)
            );
          }

          if (nmlRequired && !(Number(r.neighborhood_member_level) >= 1)) return false;
          //if (trusteeClerkRequired && !isPgTrue(r.township_trustee_or_clerk)) return false;
          if (strongVoterRequired && !isPgTrue(r.strong_voter)) return false;
          if (youngStrongVoterRequired && !isPgTrue(r.young_strong_voter)) return false;
          if (inactiveRequired && String(r.voterstatus || '').trim().toLowerCase() !== 'inactive') return false;
          //if (needsRideRequired && !isPgTrue(r.needs_ride_to_poll)) return false;
          if (neighborhoodNumberRequired && !(Number(r.neighborhood_number) > 0)) return false;

          return true;
        });

        // Count matching registered voters for the badge label (excludes unoccupied units)
        const matchingRegisteredCount = matchingRecords.filter(
          r => String(r.party || '').trim().toUpperCase() !== 'NOT REGISTERED'
        ).length;

        const labelEl = marker.content?.querySelector('.marker-label');
        if (labelEl) {
          labelEl.textContent = `${matchingRegisteredCount} voters`;
        }

        // Recompute proportional pie slices based on currently matching records
        const pieEl = marker.content?.querySelector('.cluster-pie');
        if (pieEl) {
          pieEl.style.background = buildClusterPieGradient(matchingRecords);
        }

        // Keep the text party breakdown synced with the active filter state
        const partySummaryEl = marker.content?.querySelector('.party-summary');
        if (partySummaryEl) {
          const partyCounts = matchingRecords.reduce((acc, m) => {
            const p = m.party || 'UNK';
            acc[p] = (acc[p] || 0) + 1;
            return acc;
          }, {});
          partySummaryEl.textContent = Object.entries(partyCounts)
            .map(([party, count]) => `${party}: ${count}`)
            .join(', ');
        }

        const shouldBeVisible = matchesArea && matchingRecords.length > 0;
        if (marker.element) {
          marker.element.style.display = shouldBeVisible ? 'block' : 'none';
        }

      // =========================================================================
      // BRANCH B: SINGLE-FAMILY / INDIVIDUAL PIN MARKER
      // =========================================================================
      } else {
        const isStrongVoter = isPgTrue(metadata.strong_voter);
        const isYoungStrongVoter = isPgTrue(metadata.young_strong_voter);
        const isInactive = String(metadata.voterstatus || '').trim().toLowerCase() === 'inactive';
        //const isNeedsRide = isPgTrue(metadata.needs_ride_to_poll);
        //const isTrusteeClerk = isPgTrue(metadata.township_trustee_or_clerk);
        const isNeighborhoodMember = Number(metadata.neighborhood_member_level) > 0;
        const hasNeighborhoodNumber = Number(metadata.neighborhood_number) > 0;

        const matchesFilter =
          activeFilters.has(rawParty) &&
          (!strongVoterRequired || isStrongVoter) &&
          (!youngStrongVoterRequired || isYoungStrongVoter) &&
          (!inactiveRequired || isInactive) &&
          //(!needsRideRequired || isNeedsRide) &&
          //(!trusteeClerkRequired || isTrusteeClerk) &&
          (!nmlRequired || isNeighborhoodMember) &&
          (!neighborhoodNumberRequired || hasNeighborhoodNumber);

        const shouldBeVisible = matchesArea && matchesFilter;
        if (marker.element) {
          marker.element.style.display = shouldBeVisible ? 'block' : 'none';
        }
      }
    }
  } // end of updateMarkerVisibility

  // Normalize party string once per record
  function normalizeParty(party) {
    return String(party || '').trim().toUpperCase();
  }

  // Party filter check
  function hasPartyFilter(activeFilters) {
    return ['DEM', 'REP', 'NP', 'OTH', 'Not registered']
      .some(p => activeFilters.has(p));
  }

  function normalizeAddress(address) {
    return address
      .toLowerCase()              // case-insensitive
      .replace(/\s+/g, ' ')       // collapse multiple spaces
      .replace(/-/g, ' ')         // treat hyphens as spaces
      .trim();                    // remove leading/trailing spaces
  }  

  // Party match for counting (only DEM/REP/OTH/NP)
  function partyMatchForCounting(r, activeFilters) {
    //console.log('In partyMatchForCounting for voterid:', r.voterid, 'with party:', r.party, 'activeFilters:', Array.from(activeFilters));
    const party = normalizeParty(r.party);

    return (
      !hasPartyFilter(activeFilters) ||
      (['DEM','REP','OTH','NP'].includes(party) && activeFilters.has(party))
    );
  }

  function showLoadingMessage() {
    document.getElementById('loading-message').style.display = 'block';
  }

  function hideLoadingMessage() {
    document.getElementById('loading-message').style.display = 'none';
  }

  async function handleViewAndUpdate() {
    await handleView(); // waits for loadMarkersInBounds to finish
    //console.log('handleView completed, now updating marker visibility at', new Date().toISOString(), 'in handleViewAndUpdate');
    updateMarkerVisibility(); // runs only after handleView completes
  }

</script>

<script>
  window.COUNTY_CONFIG = <?= json_encode($countyConfig ?? [], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
</script>

<script async src="https://maps.googleapis.com/maps/api/js?key=AIzaSyC_KbKXsaVsdkaOvEHWYfP0Gn1lBGB-eRU&loading=async&callback=initMap"></script>
</body>
</html>
