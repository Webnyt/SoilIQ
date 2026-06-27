/**
 * SOILIQ Base Path
 * Detects subdirectory installs (e.g. http://localhost/soiliq/).
 */

/**
 * App root path prefix — '' at domain root, '/soiliq' in a subfolder.
 */
export function getBasePath() {
  let path = window.location.pathname;
  if (path.endsWith('/')) path = path.slice(0, -1);
  if (path.endsWith('.html')) path = path.slice(0, path.lastIndexOf('/'));
  return path === '/' ? '' : path;
}

/**
 * Resolve an app-root-relative URL (e.g. '/api/foo' or 'css/app.css').
 */
export function assetUrl(path) {
  const base = getBasePath();
  const normalized = path.startsWith('/') ? path : `/${path}`;
  return `${base}${normalized}`;
}
