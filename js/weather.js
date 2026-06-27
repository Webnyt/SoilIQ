/**
 * SOILIQ Weather Module
 * Client-side weather fetching and caching.
 */

import { getWeather as apiGetWeather } from './api.js';
import { getCoordinates } from './geo.js';
import { put, get } from './storage.js';

const CACHE_KEY = 'weather_v2';
const CACHE_TTL = 30 * 60 * 1000; // 30 minutes

/**
 * Fetch weather with GPS and cache result.
 */
export async function fetchWeather() {
  const cached = await get('cache', CACHE_KEY);
  if (cached && Date.now() - cached.timestamp < CACHE_TTL) {
    return cached.data;
  }

  const coords = await getCoordinates();
  const response = await apiGetWeather(coords.lat, coords.lon);

  const data = {
    ...response.weather,
    coordinates: response.coordinates,
  };

  await put('cache', { key: CACHE_KEY, data, timestamp: Date.now() });
  return data;
}

/**
 * Get cached weather without network request.
 */
export async function getCachedWeather() {
  const cached = await get('cache', CACHE_KEY);
  return cached ? cached.data : null;
}
