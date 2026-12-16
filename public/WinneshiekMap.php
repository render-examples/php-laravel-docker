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
    <title>Winneshiek County</title>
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

    <div class="needs-ride-filter">
      <label><input type="checkbox" value="NeedsRide" id="filter-needs-ride"> Needs Ride to Poll</label>
    </div>
    
    <div class="Township Trustee or Clerk">
      <label><input type="checkbox" value="TrusteeClerk" id="filter-trustee-clerk"> Township Trustee or Clerk</label>
    </div>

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

  let AdvancedMarkerElement; // 10-05-25 Steamlining creation of markers.
  const townshipOptions = ['none', 'all', 'Bloomfield', 'Bluffton', 'Burr Oak', 'Calmar', 'Canoe', 'Decorah', 'Frankville', 'Fremont', 'Glenwood', 'Hesper', 'Highland', 'Jackson', 'Lincoln', 'Madison', 'Military', 'Orleans', 'Pleasant', 'Springfield', 'Sumner', 'Washington'];
  const precinctOptions = ['none', 'all', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11', '12'];
  const wardOptions = ['none','all','DE1','DE2','DE3','DE4','DE5'];
  const supervisorOptions = ['none','1','2','3','4','5'];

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

  // Draw ONE boundary layer without clearing anything
  function drawBoundaryLayer(layerType, style) {
    // CRITICAL FIX: Ensure the entire promise chain is returned so Promise.all can track it.
    return fetch(`get_boundaries.php?type=${layerType}`)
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
            // A Polygon is an array of rings (e.g., [OuterRing, OptionalInnerHole1, ...])
            rings = geom.coordinates;
          } else if (geom.type === "MultiPolygon") {
            // A MultiPolygon is an array of Polygons. 
            // Using .flat() only goes one level deep, which splits coordinates incorrectly.
            // Instead, use .forEach or .reduce to cleanly collect all rings across all polygons.
            geom.coordinates.forEach((polygonCoordinates) => {
              rings = rings.concat(polygonCoordinates);
            });
          }

          rings.forEach((ring) => {
            // Double-check the ring has valid coordinate pairs before parsing
            if (!Array.isArray(ring) || ring.length === 0) return;

            const path = ring.map((coord) => ({ lat: coord[1], lng: coord[0] }));

            const polygon = new google.maps.Polygon({
              paths: path,
              strokeColor: style.strokeColor,
              strokeOpacity: 0.8,
              strokeWeight: 2,
              fillColor: style.fillColor,
              fillOpacity: 0.35,
              clickable: true, // UPDATE: Changed from false to true to allow click events

              // UPDATE: Force neighborhoods to sit on top of all other boundary layers
              zIndex: layerType === "neighborhoods" ? 10 : 1,              
              
              // UPDATE: Inject custom data properties directly onto the polygon object
              dbId: feature.properties?.id ?? null,
              neighborhoodName: feature.properties?.name ?? "Unnamed entity",
              layerType: layerType
            });

            // UPDATE: Ensure this exact syntax is used for the polygon click
            if (layerType === "neighborhoods") {
              google.maps.event.addListener(polygon, 'click', function(event) {
                // Safety check: verify we have coordinates and a valid map instance
                if (event.latLng) {
                  showNeighborhoodPopup(this, event.latLng);
                }
              });
            }            

            const hasOverride =
              feature.properties?.override_lat != null &&
              feature.properties?.override_lng != null;

            const position = hasOverride
              ? { lat: feature.properties.override_lat, lng: feature.properties.override_lng }
              : getPolygonCentroid(polygon.getPath());

            const labelDiv = document.createElement("div");
            labelDiv.className = "township-label";
            labelDiv.textContent = feature.properties?.name ?? "Unnamed entity";

            const marker = new google.maps.marker.AdvancedMarkerElement({
              position,
              map,
              content: labelDiv,
              collisionBehavior: google.maps.CollisionBehavior.REQUIRED,
            });

            drawnPolygonMarkers.push(marker);
            polygon.setMap(map);
            drawnPolygons.push(polygon);
          });
        });
      })
      .catch((error) => {
        // Catch and log block errors smoothly without throwing fatal application breaks
        console.error(`Error loading ${layerType} boundaries:`, error);
      });
  }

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
    const validTypes = ["township", "precinct", "supervisor", "neighborhoods"];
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
  }

  function getPolygonCentroid(path) {
    let lat = 0, lng = 0;
    path.forEach(function(coord) {
      lat += coord.lat();
      lng += coord.lng();
    });
    return { lat: lat / path.length, lng: lng / path.length };
  }

  // In your main HTML file
  async function loadMarkersInBounds(view, area) {
    showLoadingMessage();

    const bounds = map.getBounds();
    const ne = bounds.getNorthEast();
    const sw = bounds.getSouthWest();
    const allFilters = Array.from(window.activeFilters);
    const parties = allFilters.filter(f =>
      ['DEM', 'REP', 'NP', 'OTH', 'NOT REGISTERED'].includes(f)
    );

    const partyParams = parties.map(p => `parties[]=${encodeURIComponent(p)}`).join('&');

    //console.log('Fetching markers with parties:', parties, 'and params:', partyParams);

    let townshipParams = '';
    let precinctParams = '';
    let wardParams = '';
    let supervisorParams = '';
    
    switch (view) {
      case 'township':
        townshipParams = `townships=${encodeURIComponent(area)}`;
        break;
      case 'precinct':
        precinctParams = `precincts=${encodeURIComponent(area)}`;
        break;
      case 'ward':
        wardParams = `wards=${encodeURIComponent(area)}`;
        break;
      case 'supervisor':
        supervisorParams = `supervisors=${encodeURIComponent(area)}`;
        break;
    }

    const filterInactiveOnly = document.getElementById('filter-voterstatus').checked;
    const filterStrongVotersOnly = document.getElementById('filter-strongvoters').checked;
    const filterYoungStrongVotersOnly = document.getElementById('filter-youngstrongvoters').checked;
    const filterNeedsRide = document.getElementById('filter-needs-ride').checked;
    const filterNotRegistered = document.getElementById('filter-nr').checked;

    const contentString = `
    <div style="max-height: 200px; overflow-y: auto;">
      <p>This is a long block of text that will scroll if it exceeds 200px in height.</p>
      <p>More content...</p>
      <p>Even more content...</p>
    </div>
    `;

    const infoWindow = new google.maps.InfoWindow({
      content: contentString
    });

    const voterIdArray = []; //Moved outside fetch to accumulate IDs across all markers
    const voterAptArray = []; // Moved outside fetch to accumulate apt info

    const AllParties = 'parties[]=DEM&parties[]=REP&parties[]=NP&parties[]=OTH&parties[]=NOT%20REGISTERED';

    const url = `get_markers.php?north=${ne.lat()}&south=${sw.lat()}&east=${ne.lng()}&west=${sw.lng()}&${AllParties}&${townshipParams}&${precinctParams}&${wardParams}&${supervisorParams}`;
    //const url = 'markers.json';

    try {
      const response = await fetch(url);
      //console.log('Response received at', new Date().toISOString());

      const data = await response.json();
      //console.log('Data structure:', data);

      if (data.markers) {
        //console.log('Markers loaded:', data.markers.length);
        const positionGroups = {};
        for (const markerData of data.markers) {
          const positionKey = `${markerData.latitude},${markerData.longitude}`;
          if (!positionGroups[positionKey]) {
            positionGroups[positionKey] = [];
          }
          positionGroups[positionKey].push(markerData);
        }

        for (const group of Object.values(positionGroups)) {
          group.sort((a, b) => {
            const nameA = a.last_name || '';
            const nameB = b.last_name || '';
            return nameA.localeCompare(nameB);
          });

        let voterIdArray = []; // Local array for clustered markers
        let voterAptArray = []; // Local array for apartment info
        let voterPartyArray = []; // Local array for party info
        const markerData = group[0];

        const groupHasStrongVoter = group.some(m => String(m.strong_voter).toLowerCase() === "t");
        const groupHasStrongVoterCount = group.filter(m => String(m.strong_voter).toLowerCase() === "t").length;
        const groupHasYoungStrongVoter = group.some(m => String(m.young_strong_voter).toLowerCase() === "t");
        const groupHasYoungStrongVoterCount = group.filter(m => String(m.young_strong_voter).toLowerCase() === "t").length;
        const groupHasInactive = group.some(m => m.voterstatus && m.voterstatus.toLowerCase().trim() === 'inactive');
        const groupHasInactiveCount = group.filter(m => m.voterstatus && m.voterstatus.toLowerCase().trim() === 'inactive').length;
        const groupHasNeedsRide = group.some(m => String(m.needs_ride_to_poll).toLowerCase() === "t");
        const groupHasTrusteeClerk = group.some(m => m.township_trustee_or_clerk && m.township_trustee_or_clerk.toLowerCase() === 't');
        const groupHasNeedsRideCount = group.filter(m => String(m.needs_ride_to_poll).toLowerCase() === "t").length;
        const groupHasTrusteeClerkCount = group.filter(m => m.township_trustee_or_clerk && m.township_trustee_or_clerk.toLowerCase() === 't').length;
        const groupHasNeighborhoodMember = group.some(m => Number(m.neighborhood_member_level) > 0);
        const groupHasNeighborhoodMemberCount = group.filter(m => Number(m.neighborhood_member_level) > 0).length;          

        let shouldInclude;

        //console.log('m.party for group:', group.map(m => m.party)); // Returns valid party values
        //console.log('Coordinates for group:', group.map(m => `${m.latitude},${m.longitude}`));

        // ✅ Apply full filter stack for registered voters
        for (const m of group) {
            voterIdArray.push(m.voterid);
            voterAptArray.push(m.apartment);
            voterPartyArray.push(m.party);
          } // End for m of group

          const labelText = `${voterIdArray.length} voters\n`;
          const address = group[0]?.address || 'Unknown address';

          const namesList = group
            .map(m => {
              if (m.party === 'NOT REGISTERED') {
                //return `(Not registered) ${m.apartment}`;
                //return `(Not registered) ${m.apartment} — Assessed Value: ${m.assessed_value}`;
                return `(Not registered) ${m.apartment} — Assessed Value: $${Number(m.assessed_value).toLocaleString('en-US', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;
                //return `(Nothing registered) ${m.apartment}`;
              } else {
                return `${m.first_name} ${m.last_name} ${m.apartment} (${m.party})`;
              }
            })
            .join('\r\n');

            //console.log('Creating marker for address:', address, 'with voters:\n', namesList);

          // If voterIdArray is > 10, use circle with count label. Otherwise, use offset markers.
          if (voterIdArray.length > 10) {
            group.forEach(markerData => {
              //console.log('Processing markerData for apartment cache:', markerData);
              const voterId = markerData.voterid;

                const aptMarkerData = {
                  position: {
                    lat: parseFloat(markerData.latitude),
                    lng: parseFloat(markerData.longitude)
                  },
                  name: `${markerData.first_name} ${markerData.last_name}`,
                  address: normalizeAddress(markerData.address),
                  voterId: voterId,
                  party: markerData.party,
                  precinct: markerData.precinct,
                  township: markerData.township,
                  ward: markerData.ward,
                  supervisor: markerData.supervisor,
                  strong_voter: markerData.strong_voter,
                  young_strong_voter: markerData.young_strong_voter,
                  voterstatus: markerData.voterstatus,
                  needs_ride_to_poll: markerData.needs_ride_to_poll,
                  township_trustee_or_clerk: markerData.township_trustee_or_clerk,
                  neighborhood_member_level: markerData.neighborhood_member_level,
                  neighborhood_number: markerData.neighborhood_number
                };

                const addressKey = normalizeAddress(markerData.address);
                if (!markerApartmentCache[addressKey]) {
                  markerApartmentCache[addressKey] = [];
                }

                const records = markerApartmentCache[addressKey];
                if (!records.some(r => r.voterId === voterId)) {
                  records.push(aptMarkerData);
                  //console.log("Cache updated for address:", addressKey, records);
                }              
              }); // End for group.forEach
            if (!markerCache.has(voterIdArray[1])) {
              const container = document.createElement('div');
              container.style.position = 'relative';
              container.style.display = 'flex';
              container.style.flexDirection = 'column';
              container.style.alignItems = 'center';

              const circle = document.createElement('div');
              circle.style.width = '40px';       // scale * 2
              circle.style.height = '40px';
              circle.style.borderRadius = '50%';
              circle.style.backgroundColor = '#FFFF00';  // fillColor
              circle.style.opacity = '0.9';              // fillOpacity
              circle.style.border = '1px solid #fff';    // strokeColor + strokeWeight
              circle.style.boxSizing = 'border-box';
            
              // Label
              const label = document.createElement('div');
              label.className = 'marker-label'; // give it a class for easy lookup              
              label.textContent = labelText; // or dynamic content
              label.style.position = 'absolute';
              label.style.top = '50%';
              label.style.left = '50%';
              label.style.transform = 'translate(-50%, -50%)';
              label.style.fontSize = '16px';
              label.style.fontWeight = 'bold';
              label.style.color = '#000';

              // Assemble
              container.appendChild(circle);
              container.appendChild(label);

              const partyCounts = group.reduce((acc, m) => {
                const party = m.party || 'UNK';
                acc[party] = (acc[party] || 0) + 1;
                return acc;
              },
              {} // Needed apparently. Otherwise, includes latitude, etc.
              ); // End of reduce

              const partySummary = Object.entries(partyCounts).map(([party, count]) => `${party}: ${count}`).join(', ');

              // Assuming group is your array of marker objects
              const nmlCount = group.reduce((acc, m) => {
                const level = m.neighborhood_member_level;
                if (level >= 1) {   // ✅ include all levels 1 and above
                  acc++;
                }
                return acc;
              }, 0);

              const tooltipContent = `${address}`;

              // Party summary node
              const partyNode = document.createElement('div');
              partyNode.className = 'party-summary';
              partyNode.textContent = partySummary;
              container.appendChild(partyNode);              

              // Apartment flag node
              const apartmentNode = document.createElement('div');
              apartmentNode.className = 'marker-apartment';
              apartmentNode.dataset.isApartment = "true"; // metadata flag
              container.appendChild(apartmentNode);

              container.title = tooltipContent;
              
              const marker = new AdvancedMarkerElement({
                position: {
                  lat: parseFloat(markerData.latitude),
                  lng: parseFloat(markerData.longitude)
                },
                map: map,                
                content: container,

                // 05-18-26 ADD THESE TWO LINES:
                gmpClickable: true, // Tells Google Maps that clicks on the visual icon elements are expected
                zIndex: 10          // Higher than polygons (1), but lower than apartments                
              }); // End of marker

              // Attach metadata so you can query later
              marker.address = normalizeAddress(markerData.address);
              marker.party = markerData.party;
              marker.voterId = markerData.voterId;

              marker.metadata = {
                precinct: markerData.precinct,
                township: markerData.township,
                ward: markerData.ward,
                supervisor: markerData.supervisor,
                strong_voter: markerData.strong_voter,
                young_strong_voter: markerData.young_strong_voter,
                voterstatus: markerData.voterstatus,
                needs_ride_to_poll: markerData.needs_ride_to_poll,
                township_trustee_or_clerk: markerData.township_trustee_or_clerk,
                neighborhood_member_level: markerData.neighborhood_member_level,
                neighborhood_number: markerData.neighborhood_number
              };                      

              attachClusteredMarkerClick(marker, voterIdArray, voterPartyArray, address, voterAptArray, map, infoWindow, activeFilters);

              marker.data = markerData; // Stuff things party, etc. 
              markerCache.set(voterIdArray[1], marker); // cache for reuse
              window.allMarkers.push(marker); // For "clustered" Markers
            }
          } else { // End if voterIdArray.length > 10
            group.forEach(markerData => {
              voterIdArray.forEach((id, index) => {
                if (id === markerData.voterid) {
                  if (!markerCache.has(markerData.voterid)) {   
                    const baseSize = 24;
                    const sizeReduction = -4;
                    const minSize = 12;
                    const markerSize = Math.max(baseSize - (index * sizeReduction), minSize);
                    const offset = index * 3;
                    const party = markerData.party;
                    const precinct = markerData.precinct;
                    const township = markerData.township;
                    const ward = markerData.ward;
                    const supervisor = markerData.supervisor;

                    const markerElement = document.createElement('div');
                    markerElement.className = 'custom-marker';
                    markerElement.dataset.party = markerData.party;
                    markerElement.dataset.township = markerData.township;
                    markerElement.innerHTML = `
                      <svg viewBox="0 0 24 24" 
                      width="${markerSize}" 
                      height="${markerSize}" 
                      style="margin-left: ${offset}px; margin-top: ${-offset}px;">
                      <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7z" 
                      fill="${getPartyColor(markerData.party, markerData.voterstatus)}" 
                      stroke="black" stroke-width="1"/>
                      </svg>
                    `;

                    const tooltipContent = `${address}\r\n${namesList}`;

                    markerElement.title = tooltipContent;

                    const marker = new AdvancedMarkerElement({
                      position: {
                        lat: parseFloat(markerData.latitude),
                        lng: parseFloat(markerData.longitude)
                      },
                      map: map,
                      content: markerElement,
                      // 05-18-26 ADD THIS LINE:
                      gmpClickable: true,
                      
                      // KEEP/MODIFY YOUR ZINDEX: Ensure it falls gracefully but remains high
                      zIndex: 1000 - index                      
                      //zIndex: 1000 - index
                    }); // End of marker

                    // 3. Insert the flashing logic RIGHT HERE 
                    // if (
                    //   markerData.party === 'NOT REGISTERED' && 
                    //   Number(markerData.assessed_value) === 0 
                    // ) {
                    //   makeMarkerFlash(marker); 
                    // }

                    //console.log('unit_type:', markerData.apartment); // 02-06-26 unit_type currently undefined
                    if (
                      markerData.party === 'NOT REGISTERED' &&
                      Number(markerData.assessed_value) === 0 &&
                      (!markerData.apartment || markerData.apartment === '')
                    ) {
                      makeMarkerFlash(marker);
                    }

                    // Attach metadata manually
                    marker.metadata = {
                      party,
                      precinct,
                      township,
                      ward,
                      supervisor,
                      strong_voter: markerData.strong_voter,
                      young_strong_voter: markerData.young_strong_voter,
                      voterstatus: markerData.voterstatus,
                      needs_ride_to_poll: markerData.needs_ride_to_poll,
                      township_trustee_or_clerk: markerData.township_trustee_or_clerk,
                      neighborhood_member_level: markerData.neighborhood_member_level,
                      neighborhood_number: markerData.neighborhood_number
                    };                      

                    attachClusteredMarkerClick(marker, voterIdArray, voterPartyArray, address, voterAptArray, map, infoWindow, activeFilters);

                    marker.data = markerData; // Stuff things party, etc. 
                    markerCache.set(markerData.voterid, marker); // cache for reuse
                    window.allMarkers.push(marker); // For non-clustered Markers

                    //console.log('Created marker for voterid:', markerData.voterid, 'at', new Date().toISOString(), 'with metadata:', marker.metadata);
                  } // end if if (!markerCache.has(markerData.voterid))
                } // End of id check
              }); // End of voterIdArray.forEach
            }); // End of group.forEach (groups < 10)
          } // End of else (voterIdArray.length <= 10
        }
      }
    } catch (error) { // End of try-catch
      console.error('Error in loadMarkersInBounds fetch:', error);
    }
    hideLoadingMessage();
  } // End of loadMarkersInBounds

  const ENABLE_MARKER_CLICK = true;

  function attachClusteredMarkerClick(marker,voterIdArray,voterPartyArray,address,voterAptArray,map,infoWindow,activeFilters) { // <-- pass in your ActiveFilters set
    marker.addListener('click', () => {
      if (!ENABLE_MARKER_CLICK) return;

      const fetchPromises = voterIdArray.map((id, index) => {
        const apt_info = voterAptArray[index];

        if (voterPartyArray[index].toLowerCase() === 'not registered') {
          return Promise.resolve({
            first_name: 'Not Registered',
            last_name: '',
            apt_info: apt_info,
            party: 'Not Registered'
          });
        } else {
          return fetch(`/get_voter_details.php?regn_num=${id}`)
            .then(res => res.json())
            .then(voter => ({ ...voter, apt_info })); // attach apt_info to fetched voter
        }
      });

      Promise.all(fetchPromises).then(voterDetailsArray => {
        // Filter by ActiveFilters before rendering
        const filteredVoters = voterDetailsArray.filter(voter => {
          if (voter.first_name === 'Not Registered') {
            // Always include "Not Registered" entries
            return true;
          }
          return activeFilters.has(voter.party);
        });

        const voterBlocks = filteredVoters.map(voter => {
          if (voter.first_name === 'Not Registered') {
            return `
              <div style="margin-bottom: 8px;">
                <strong>Not Registered ${voter.apt_info}</strong>
              </div>
            `;
          }

          const age = voter.birthdate ? calculateAge(voter.birthdate) : 'Unknown';
          const history = voter.general_election_history || 'None';
          const strong = voter.strong_voter === 't' ? 'Yes' : 'No';
          const youngStrong = voter.young_strong_voter === 't' ? 'Yes' : 'No';
          const needsRide = voter.needs_ride_to_poll === 't' ? 'Yes' : 'No';
          const trusteeClerk = voter.township_trustee_or_clerk === 't' ? 'Yes' : 'No';
          const neighborhoodMember = Number(voter.neighborhood_member_level) > 0 ? 'Yes' : 'No';
          const neighborhood_number = voter.neighborhood_number ? `#${voter.neighborhood_number}` : 'N/A'; // Updated to show number if available 

          return `
            <div style="margin-bottom: 8px;">
              <strong>${voter.first_name} ${voter.last_name} ${voter.apt_info}</strong><br>
              Party: ${voter.party}<br>
              Status: ${voter.voterstatus}<br>
              Age: ${age}<br>
              History: ${history}<br>
              Strong Voter: ${strong}<br>
              Young Strong Voter: ${youngStrong}<br>
              Needs ride to poll: ${needsRide}<br>
              Township Trustee or Clerk: ${trusteeClerk}<br>
              Neighborhood Member: ${neighborhoodMember}<br>
              Neighborhood Number: ${neighborhood_number}
            </div>
          `;
        }).join('<hr>');

        const htmlContent = `
          <div style="max-width: 300px; font-size: 12px;">
            <strong>${address}</strong><br><br>
            ${voterBlocks || '<em>No voters match selected filters.</em>'}
          </div>
        `;

        infoWindow.setContent(htmlContent);
        infoWindow.open(map, marker);
      }).catch(err => {
        console.error('Error fetching voter details:', err);
        infoWindow.setContent('<div>Error loading voter details.</div>');
        infoWindow.open(map, marker);
      });
    });
  } // end of attachClusteredMarkerClick

  function calculateAge(birthdateStr) {
    const birthdate = new Date(birthdateStr);
    const today = new Date();

    let age = today.getFullYear() - birthdate.getFullYear();
    const monthDiff = today.getMonth() - birthdate.getMonth();
    const dayDiff = today.getDate() - birthdate.getDate();

    if (monthDiff < 0 || (monthDiff === 0 && dayDiff < 0)) {
      age--; // birthday hasn't occurred yet this year
    }

    return age;
  }

  function getPartyColor(party,voterstatus) {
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
    // Default center if no saved state
    const defaultCenter = { lat: 43.2844, lng: -91.8237 };
    const defaultZoom = 11.3;

    // Restore saved state
    const savedZoom = localStorage.getItem("mapZoom");
    const savedBounds = localStorage.getItem("mapBounds");

    // Import libraries
    const { Map } = await google.maps.importLibrary("maps");
    const { AdvancedMarkerElement: AME } = await google.maps.importLibrary("marker");
    const { DrawingManager } = await google.maps.importLibrary("drawing");

    AdvancedMarkerElement = AME; // expose globally if needed

    // Create the map instance
    map = new Map(document.getElementById("map"), {
      zoom: defaultZoom,
      center: defaultCenter,
      mapId: "d2dc915212929407d8b8bd36",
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
      localStorage.setItem("mapZoom", map.getZoom());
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
        localStorage.setItem("mapBounds", JSON.stringify(boundsObj));
        localStorage.setItem("mapZoom", map.getZoom());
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
    window.currentViewType = "precinct";
    populateAreaOptions("precinct");

    drawPolygons(["precinct"]);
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

  function updateMarkerVisibility() {
    const keys = Object.keys(markerApartmentCache);
    const markers = window.allMarkers;
    const total = markers?.length || 0;
    //console.log('Total markers to evaluate for visibility:', total);
    if (total === 0) return;

    const viewType = window.currentViewType?.trim();
    const selectedArea = window.selectedAreaValue?.trim();
    const activeFilters = window.activeFilters || new Set();

    for (const marker of markers) {
      const metadata = marker.metadata || {};
      const rawParty = String(metadata.party).trim();
      const party = rawParty.toUpperCase();

      const isStrongVoter = String(metadata.strong_voter).toLowerCase() === "t";
      const isYoungStrongVoter = String(metadata.young_strong_voter).toLowerCase() === "t";
      const isInactive = String(metadata.voterstatus).toLowerCase().trim() === "inactive";
      const isNeedsRide = String(metadata.needs_ride_to_poll).toLowerCase() === "t";
      const isTrusteeClerk = String(metadata.township_trustee_or_clerk).toLowerCase() === "t";
      const isNeighborhoodMember = Number(metadata.neighborhood_member_level) > 0;
      const isNotRegistered = rawParty.toLowerCase() === 'not registered';
      const hasNeighborhoodNumber = Number(metadata.neighborhood_number) > 0;
      //console.log('Evaluating marker for visibility:', marker.address, 'Neighborhood Number:', metadata.neighborhood_number); // Shows neighborhood number
      //console.log('Neighborhood Number for marker at:', metadata.neighborhood_number, 'hasNeighborhoodNumber:', hasNeighborhoodNumber);

      let matchesArea = false;

      if (!selectedArea || selectedArea.toLowerCase() === 'all') {
        matchesArea = true;
      } else {
        switch (viewType) {
          case 'precinct':
            matchesArea = String(metadata.precinct).trim().toLowerCase() === selectedArea.toLowerCase();
            break;

          case 'township':
            matchesArea = String(metadata.township).trim().toLowerCase() === selectedArea.toLowerCase();
            break;

          case 'ward':
            matchesArea = String(metadata.ward).trim().toLowerCase() === selectedArea.toLowerCase();
            break;

          case 'supervisor':
            matchesArea = String(metadata.supervisor).trim().toLowerCase() === selectedArea.toLowerCase();
            break;

          default:
            matchesArea = false;
        }
      }
      const title = marker.content?.title ?? '';

      // Check if marker is flagged as apartment
      const isApartmentMarker = marker.content.querySelector('.marker-apartment')?.dataset.isApartment === "true";

      const nmlRequired = activeFilters.has('NeighborhoodMember');
      const trusteeClerkRequired = activeFilters.has('TrusteeClerk');
      const strongVoterRequired = activeFilters.has('StrongVoter');
      const youngStrongVoterRequired = activeFilters.has('YoungStrongVoter');
      const inactiveRequired = activeFilters.has('Inactive');
      const needsRideRequired = activeFilters.has('NeedsRide');
      const neighborhoodNumberRequired = activeFilters.has('Neighborhood_Number_Only');

      let partyMatch;
      if (isApartmentMarker) {
        // ✅ Apartment markers: look up all residents at this address
        const residents = markerApartmentCache[marker.address] || []; 

        partyMatch = residents.some(resident => activeFilters.has(resident.party));
      } else {
        partyMatch = activeFilters.has(party);
      }

      let neighborhoodMemberMatch = false;
      if (isApartmentMarker && nmlRequired) {
        const lookupKey = normalizeAddress(marker.address);
        const apartmentRecords = markerApartmentCache[lookupKey] || [];

        neighborhoodMemberMatch = apartmentRecords.some(r =>
          activeFilters.has(r.party) &&
          Number(r.neighborhood_member_level) >= 1
        );
      } else if (!isApartmentMarker && nmlRequired) {
        neighborhoodMemberMatch = isNeighborhoodMember;
      }

      let trusteeClerkMatch = false;

      if (isApartmentMarker && trusteeClerkRequired) {
        const lookupKey = normalizeAddress(marker.address);
        const apartmentRecords = markerApartmentCache[lookupKey] || [];

        // Check if any resident at this address matches the active party filter
        // AND has township_trustee_or_clerk set to true
        trusteeClerkMatch = apartmentRecords.some(r =>
          activeFilters.has(r.party) &&
          Boolean(r.township_trustee_or_clerk) // assumes true/false or truthy/falsy
        );
      } else if (!isApartmentMarker && trusteeClerkRequired) {
        trusteeClerkMatch = isTrusteeClerk; // single marker already has this flag
      }

      let strongVoterMatch = false;

      if (isApartmentMarker && strongVoterRequired) {
        //const lookupKey = marker.address;
        const lookupKey = normalizeAddress(marker.address);
        const apartmentRecords = markerApartmentCache[lookupKey] || [];

        // Check if any resident at this address matches the active party filter
        // AND has township_trustee_or_clerk set to true
        strongVoterMatch = apartmentRecords.some(r =>
          activeFilters.has(r.party) &&
          Boolean(r.strong_voter) // assumes true/false or truthy/falsy
        );
      } else if (!isApartmentMarker && strongVoterRequired) {
        strongVoterMatch = isStrongVoter; // single marker already has this flag
      }

      let youngStrongVoterMatch = false;

      if (isApartmentMarker && youngStrongVoterRequired) {
        //const lookupKey = marker.address;
        const lookupKey = normalizeAddress(marker.address);
        const apartmentRecords = markerApartmentCache[lookupKey] || [];

        // Check if any resident at this address matches the active party filter
        // AND has township_trustee_or_clerk set to true
        youngStrongVoterMatch = apartmentRecords.some(r =>
          activeFilters.has(r.party) &&
          Boolean(r.young_strong_voter) // assumes true/false or truthy/falsy
        );
      } else if (!isApartmentMarker && youngStrongVoterRequired) {
        youngStrongVoterMatch = marker.isYoungStrongVoter; // single marker already has this flag
      }

      let inactiveMatch = false;

      if (isApartmentMarker && inactiveRequired) {
        //const lookupKey = marker.address;
        const lookupKey = normalizeAddress(marker.address);
        const apartmentRecords = markerApartmentCache[lookupKey] || [];

        // Check if any resident at this address matches the active party filter
        // AND has voterstatus set to "inactive"
        inactiveMatch = apartmentRecords.some(r =>
          activeFilters.has(r.party) &&
          String(r.voterstatus).trim().toLowerCase() === "inactive"
        );
      } else if (!isApartmentMarker && inactiveRequired) {
        // For a single marker, assume you’ve already normalized voterstatus
        inactiveMatch = String(marker.voterstatus).trim().toLowerCase() === "inactive";
      }

      let needsRideMatch = false;

      if (isApartmentMarker && needsRideRequired) {
        const lookupKey = normalizeAddress(marker.address);
        const apartmentRecords = markerApartmentCache[lookupKey] || [];

        // Check if any resident at this address matches the active party filter
        // AND has needs_ride_to_poll set to true
        needsRideMatch = apartmentRecords.some(r =>
          activeFilters.has(r.party) &&
          Boolean(r.needs_ride_to_poll) // assumes true/false or truthy/falsy
        );
      } else if (!isApartmentMarker && needsRideRequired) {
        // For a single marker, check the flag directly
        needsRideMatch = Boolean(marker.needs_ride_to_poll);
      }

      let hasNeighborhoodNumberMatch = false;

      if (isApartmentMarker && activeFilters.has('Neighborhood_Number_Only')) {
        const lookupKey = normalizeAddress(marker.address);
        const apartmentRecords = markerApartmentCache[lookupKey] || [];

        hasNeighborhoodNumberMatch = apartmentRecords.some(r =>
          activeFilters.has(r.party) &&
          Number(r.neighborhood_number) > 0
        );
      } else if (!isApartmentMarker && activeFilters.has('Neighborhood_Number_Only')) {
        hasNeighborhoodNumberMatch = hasNeighborhoodNumber;
      }
      //console.log('Marker:', title, '| hasNeighborhoodNumberMatch:', hasNeighborhoodNumberMatch, '| hasNeighborhoodNumber:', hasNeighborhoodNumber);

      const matchesFilter =
        (!activeFilters.has('Strong') || isStrongVoter) &&
        (!activeFilters.has('YoungStrong') || isYoungStrongVoter) &&
        (!activeFilters.has('Inactive') || isInactive) &&
        (!activeFilters.has('NeedsRide') || isNeedsRide) &&
        (!activeFilters.has('TrusteeClerk') || isTrusteeClerk) &&
        (!activeFilters.has('Neighborhood_Number_Only') || hasNeighborhoodNumberMatch) &&
        (!nmlRequired || neighborhoodMemberMatch) &&
        (
          isApartmentMarker
            ? (hasPartyFilter && partyMatch)
            : partyMatch
        );

      //console.log('Marker:', title, 'TrusteeClerkMatch:', trusteeClerkMatch,'matchesFilter:', matchesFilter); 
      //console.log('Marker:',title,'| hasNeighborhoodNumberMatch:',hasNeighborhoodNumberMatch,'| matchesFilter:',matchesFilter);

      let shouldBeVisible = false;
      if (isApartmentMarker) {
        const lookupKey = normalizeAddress(marker.address);
        const apartmentRecords = markerApartmentCache[lookupKey] || [];
        //console.log('lookupKey for apartment marker:', lookupKey, '.apartmentRecords count:', apartmentRecords.length);
        //console.log(`Evaluating Apartment Marker: ${title} | Total Residents: ${apartmentRecords.length}`);
        let matchingCount = 0;
        apartmentRecords.forEach(r => {
          const neighborhoodMemberMatchforCount =
            (!activeFilters.has('NeighborhoodMember')) ||
            Number(r.neighborhood_member_level) >= 1;

          const partyMatch = partyMatchForCounting(r, activeFilters);
          //console.log('partyMatchForCounting for voterid:', r.voterid, 'with party:', r.party, 'result:', partyMatch);
          if (partyMatch) {
            matchingCount++;
          }
        });

        shouldBeVisible =
          matchesArea &&
          matchesFilter &&
          (matchingCount > 0);

        //console.log(`Apartment Marker: ${title} | Matching Count: ${matchingCount} | Visible: ${shouldBeVisible}`);

        // Update the marker label with the count
        const labelEl = marker.content.querySelector('.marker-label');
        if (labelEl) {
          labelEl.textContent = `${matchingCount} voters`;
        }
      } else {
        shouldBeVisible = matchesArea && matchesFilter;
      }

      if (marker.element) {
        marker.element.style.display = shouldBeVisible ? 'block' : 'none';
      }
      //console.log(`Marker: ${title} | Neieghborhood Number: ${metadata.neighborhood_number} | Neighborhood Number Match: ${hasNeighborhoodNumberMatch} | Visible: ${shouldBeVisible}`);
    }
  } // End of updateMarkerVisibility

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
<script async src="https://maps.googleapis.com/maps/api/js?key=AIzaSyC_KbKXsaVsdkaOvEHWYfP0Gn1lBGB-eRU&loading=async&callback=initMap"></script>
</body>
</html>
