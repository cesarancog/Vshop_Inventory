/** Small fetch wrapper for the Laravel API using cookie sessions and CSRF. */

export class ApiError extends Error {
  constructor(status, message, errors = {}) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

let onUnauthorized = () => {};
export const setUnauthorizedHandler = (handler) => {
  onUnauthorized = handler;
};

const cookie = (name) => {
  const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`));
  return match ? decodeURIComponent(match[1]) : null;
};

export const refreshCsrf = () => fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' });

export function queryString(params = {}) {
  const search = new URLSearchParams();
  Object.entries(params).forEach(([key, value]) => {
    if (value !== undefined && value !== null && value !== '') search.set(key, value);
  });
  const text = search.toString();
  return text ? `?${text}` : '';
}

async function send(method, path, body) {
  const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  const token = cookie('XSRF-TOKEN');
  if (token) headers['X-XSRF-TOKEN'] = token;

  const isForm = body instanceof FormData;
  if (body !== undefined && !isForm) headers['Content-Type'] = 'application/json';

  try {
    return await fetch(`/api/${path}`, {
      method,
      headers,
      credentials: 'same-origin',
      body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
    });
  } catch {
    throw new ApiError(0, 'Cannot reach the server. Check that the API is running.');
  }
}

async function request(method, path, body) {
  if (method !== 'GET' && !cookie('XSRF-TOKEN')) await refreshCsrf();

  let response = await send(method, path, body);

  // The CSRF token expires with the session; fetch a new one and retry once.
  if (response.status === 419) {
    await refreshCsrf();
    response = await send(method, path, body);
  }

  if (response.status === 204) return null;

  const data = await response.json().catch(() => null);

  if (!response.ok) {
    if (response.status === 401 && path !== 'login') onUnauthorized();
    const message =
      data?.message || (response.status >= 500 ? 'The server could not complete the request.' : 'Request failed.');
    throw new ApiError(response.status, message, data?.errors);
  }

  if (data === null) throw new ApiError(response.status, 'The server returned an unreadable response.');

  return data;
}

export const api = {
  get: (path, params) => request('GET', path + queryString(params)),
  post: (path, body = {}) => request('POST', path, body),
  put: (path, body = {}) => request('PUT', path, body),
  delete: (path) => request('DELETE', path),
};

/** Download a file (report exports) while surfacing API errors. */
export async function download(path, params) {
  const response = await fetch(`/api/${path}${queryString(params)}`, {
    credentials: 'same-origin',
    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  });

  if (!response.ok) {
    if (response.status === 401) onUnauthorized();
    const data = await response.json().catch(() => null);
    throw new ApiError(response.status, data?.message || 'The export failed.');
  }

  const blob = await response.blob();
  const name = response.headers.get('Content-Disposition')?.match(/filename="?([^";]+)"?/)?.[1] || 'report';
  const url = URL.createObjectURL(blob);
  const link = Object.assign(document.createElement('a'), { href: url, download: name });
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
