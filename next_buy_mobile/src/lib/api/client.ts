export interface ApiRequestOptions {
  method?: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
  query?: Record<string, string | number | boolean | null | undefined>;
  body?: unknown;
  headers?: Record<string, string>;
  /** Attach the bearer token (default true). */
  auth?: boolean;
  /** Tenant id → sent as `X-Tenant-ID` header (overrides the configured tenant id). */
  tenantId?: string | null;
  /** Tenant domain → sent as `X-Tenant` header (overrides the configured tenant domain). */
  tenantDomain?: string | null;
  /** Value for the X-Company-ID header. */
  companyId?: string | number | null;
  /** Skip the 401 → refresh → retry cycle (used by the refresh call itself). */
  skipRefreshRetry?: boolean;
  /** Custom timeout in milliseconds (default 30000). */
  timeout?: number;
}

export interface ApiClientConfig {
  baseUrl?: string;
  getToken?: () => string | null;
  setToken?: (token: string | null) => void;
  /** Tenant id sent as `X-Tenant-ID` on every request (post-login, authoritative). */
  getTenantId?: () => string | null;
  /** Tenant domain sent as `X-Tenant` on every request (pre-login, from the env). */
  getTenantDomain?: () => string | null;
  /** Active company id sent as `X-Company-ID` on every request. */
  getCompanyId?: () => string | number | null;
  /** Rotate the access token; return the new token or null if refresh failed. */
  refreshToken?: () => Promise<string | null>;
  /** Invoked when the session can no longer be restored (401 + refresh failed). */
  onSessionExpired?: () => void;
}

export class ApiRequestError extends Error {
  readonly status?: number;
  readonly code?: string;
  readonly errors?: Record<string, string[]>;
  readonly isNetworkError: boolean;
  readonly payload?: unknown;

  constructor(
    message: string,
    opts?: {
      status?: number;
      code?: string;
      errors?: Record<string, string[]>;
      isNetworkError?: boolean;
      payload?: unknown;
    }
  ) {
    super(message);
    this.name = 'ApiRequestError';
    this.status = opts?.status;
    this.code = opts?.code;
    this.errors = opts?.errors;
    this.isNetworkError = opts?.isNetworkError ?? false;
    this.payload = opts?.payload;
  }
}

const config: ApiClientConfig = {
  baseUrl: '',
};

export function configureApiClient(cfg: ApiClientConfig): void {
  Object.assign(config, cfg);
}

let refreshPromise: Promise<string | null> | null = null;

async function doFetch(
  url: string,
  init: RequestInit,
  timeout: number = 30000
): Promise<{ response: Response; payload: Record<string, unknown> }> {
  let response: Response;
  try {
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), timeout);
    response = await fetch(url, { ...init, signal: controller.signal });
    clearTimeout(timeoutId);
  } catch (error) {
    if (error instanceof Error && error.name === 'AbortError') {
      throw new ApiRequestError('Request timed out', { isNetworkError: true });
    }
    if (error instanceof TypeError) {
      throw new ApiRequestError('Network request failed', { isNetworkError: true });
    }
    throw error;
  }

  const text = await response.text();
  let payload: Record<string, unknown> = {};
  if (text) {
    try {
      payload = JSON.parse(text) as Record<string, unknown>;
    } catch {
      payload = {};
    }
  }

  return { response, payload };
}

export async function apiRequest<T>(
  path: string,
  options: ApiRequestOptions = {}
): Promise<T> {
  const method = options.method ?? 'GET';
  const headers: Record<string, string> = {
    ...options.headers,
    Accept: 'application/json',
  };
  let body: string | FormData | undefined;
  if (options.body !== undefined) {
    if (options.body instanceof FormData) {
      // Multipart upload (e.g. media files) — let fetch set the boundary.
      body = options.body;
    } else {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(options.body);
    }
  }

  const attachAuth = options.auth !== false;
  if (attachAuth) {
    const token = config.getToken?.() ?? null;
    if (token) headers.Authorization = `Bearer ${token}`;
  }

  const tenantId = options.tenantId !== undefined ? options.tenantId : config.getTenantId?.() ?? null;
  const tenantDomain =
    options.tenantDomain !== undefined ? options.tenantDomain : config.getTenantDomain?.() ?? null;
  // `X-Tenant-ID` is authoritative when both are available; `X-Tenant` is the
  // pre-login domain (from env config) used to bootstrap the login request.
  if (tenantId) headers['X-Tenant-ID'] = String(tenantId);
  else if (tenantDomain) headers['X-Tenant'] = String(tenantDomain);

  const companyId =
    options.companyId !== undefined
      ? options.companyId
      : config.getCompanyId?.() ?? null;
  if (companyId) headers['X-Company-ID'] = String(companyId);

  let url = (config.baseUrl ?? '') + path;
  if (options.query) {
    const params = new URLSearchParams();
    for (const [key, value] of Object.entries(options.query)) {
      if (value !== undefined && value !== null) {
        params.append(key, String(value));
      }
    }
    const queryString = params.toString();
    if (queryString) url += `?${queryString}`;
  }

  const buildRequest = (token?: string | null): RequestInit => {
    const finalHeaders = { ...headers };
    if (attachAuth && token) finalHeaders.Authorization = `Bearer ${token}`;
    return { method, headers: finalHeaders, body };
  };

  const timeout = options.timeout ?? 30000;
  let { response, payload } = await doFetch(url, buildRequest(), timeout);

  if (
    response.status === 401 &&
    attachAuth &&
    !options.skipRefreshRetry &&
    config.refreshToken
  ) {
    refreshPromise ??= config.refreshToken().finally(() => {
      refreshPromise = null;
    });
    const newToken = await refreshPromise;

    if (newToken) {
      config.setToken?.(newToken);
      ({ response, payload } = await doFetch(url, buildRequest(newToken)));
    } else {
      config.onSessionExpired?.();
      throw new ApiRequestError('Session expired. Please sign in again.', {
        status: 401,
        code: 'unauthorized',
      });
    }
  }

  if (!response.ok) {
    const rawMessage =
      typeof payload.message === 'string'
        ? payload.message
        : typeof payload.error === 'string'
          ? payload.error
          : undefined;
    const code =
      typeof payload.error === 'string' ? payload.error : typeof payload.code === 'string' ? payload.code : undefined;

    throw new ApiRequestError(rawMessage ?? 'Request failed', {
      status: response.status,
      code,
      errors: (payload.errors as Record<string, string[]> | undefined) ?? undefined,
      payload,
    });
  }

  return payload as T;
}
