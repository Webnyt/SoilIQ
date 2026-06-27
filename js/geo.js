/**
 * SOILIQ Geolocation Module
 * GPS access with fallback to Ghana default coordinates (Kumasi).
 */

const DEFAULT_COORDS = { lat: 6.6885, lon: -1.6244, city: 'Kumasi' };

/**
 * Get current GPS coordinates with timeout and fallback.
 */
export function getCoordinates(timeout = 8000) {
  return new Promise((resolve) => {
    if (!navigator.geolocation) {
      resolve({ ...DEFAULT_COORDS, fallback: true });
      return;
    }

    const timer = setTimeout(() => {
      resolve({ ...DEFAULT_COORDS, fallback: true });
    }, timeout);

    navigator.geolocation.getCurrentPosition(
      (pos) => {
        clearTimeout(timer);
        resolve({
          lat: pos.coords.latitude,
          lon: pos.coords.longitude,
          accuracy: pos.coords.accuracy,
          fallback: false,
        });
      },
      () => {
        clearTimeout(timer);
        resolve({ ...DEFAULT_COORDS, fallback: true });
      },
      { enableHighAccuracy: false, timeout, maximumAge: 300000 }
    );
  });
}

/**
 * Calculate distance between two coordinates in km (Haversine).
 */
export function distanceKm(lat1, lon1, lat2, lon2) {
  const R = 6371;
  const dLat = (lat2 - lat1) * Math.PI / 180;
  const dLon = (lon2 - lon1) * Math.PI / 180;
  const a = Math.sin(dLat / 2) ** 2 +
    Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
    Math.sin(dLon / 2) ** 2;
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}
