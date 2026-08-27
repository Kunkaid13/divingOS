/**
 * Thin init helper around Leaflet. The map TILE/DATA provider (brief §8)
 * is decided server-side (DivingOS\Services\Maps\MapProvider) and passed
 * in via `tileConfig` — swapping providers later is a config change, not a
 * change to this file. Leaflet itself is just the rendering library, not
 * what the brief asks to stay swappable.
 */
window.DivingOS = window.DivingOS || {};

window.DivingOS.initMap = function (elementId, tileConfig, markers, options) {
  options = options || {};
  var el = document.getElementById(elementId);
  if (!el) {
    return null;
  }

  var map = L.map(elementId);

  L.tileLayer(tileConfig.tileUrlTemplate, {
    attribution: tileConfig.attribution,
    maxZoom: tileConfig.maxZoom,
  }).addTo(map);

  var bounds = [];
  (markers || []).forEach(function (marker) {
    if (marker.lat === null || marker.lng === null) {
      return;
    }
    var m = L.marker([marker.lat, marker.lng]).addTo(map);
    if (marker.popupHtml) {
      m.bindPopup(marker.popupHtml);
    }
    bounds.push([marker.lat, marker.lng]);
  });

  if (bounds.length === 1) {
    map.setView(bounds[0], options.singleMarkerZoom || 12);
  } else if (bounds.length > 1) {
    map.fitBounds(bounds, { padding: [30, 30] });
  } else {
    map.setView(options.defaultCenter || [0, 0], options.defaultZoom || 2);
  }

  return map;
};
