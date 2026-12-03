/**
 * HTTP client for every surface. Speaks the JSON contract:
 *   2xx {success, message, data?, redirect?}   422 {message, errors}
 *
 * Status handling:
 *   401 → toast + redirect to payload.redirect or <html data-login-url>, else reload
 *   403 → toast "forbidden"
 *   419 → toast "page expired" + reload (CSRF/session)
 *   422 → render field errors when a form is given; rejects with HttpError
 *         (422 with a `confirm` block: no toast, the caller asks the user — ajax-forms.js)
 *   429 → toast with Retry-After seconds
 *   5xx / network → generic toast
 *
 * Usage:
 *   import { http } from '@/core/http';
 *   const { data } = await http.post('/admin/products', formData, { form });
 */
import { notify, queueToast } from './notify';
import { showErrors, clearErrors } from './form-errors';
import { t } from './i18n';

export class HttpError extends Error {
    constructor(status, payload = {}, response = null) {
        super(payload?.message || `HTTP ${status}`);
        this.name = 'HttpError';
        this.status = status;
        this.payload = payload;
        this.errors = payload?.errors ?? {};
        this.response = response;
    }
}

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';

/**
 * The page token; a page rendered without a session (the themed 404 of an unknown URL) has
 * none, so the XSRF cookie of the session the Store API started is sent instead.
 */
const csrfHeader = () => {
    const token = csrfToken();
    const cookie = token ? null : document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1];

    return cookie ? { 'X-XSRF-TOKEN': decodeURIComponent(cookie) } : { 'X-CSRF-TOKEN': token };
};

/**
 * Language the page is shown in (<html lang>). Sent as `X-Locale` so the Store API
 * (cart, checkout, returns, reviews, ... called from a storefront page) answers in the
 * page language instead of the browser's Accept-Language. Web routes ignore it.
 */
export const pageLocale = () => {
    const lang = (document.documentElement.lang || '').toLowerCase().slice(0, 2);

    return ['ar', 'en'].includes(lang) ? lang : '';
};

const localeHeader = () => {
    const locale = pageLocale();

    return locale ? { 'X-Locale': locale } : {};
};

function buildBody(data, headers) {
    if (data === undefined || data === null) {
        return undefined;
    }

    if (data instanceof FormData || data instanceof URLSearchParams || data instanceof Blob) {
        return data;
    }

    headers['Content-Type'] = 'application/json';

    return JSON.stringify(data);
}

async function parse(response) {
    const type = response.headers.get('content-type') ?? '';

    if (type.includes('application/json')) {
        try {
            return await response.json();
        } catch {
            return {};
        }
    }

    return { message: '', raw: await response.text() };
}

function handleFailure(status, payload, response, options) {
    // 422 + `confirm`: the server asks the user to confirm (e.g. a promotion that turns the
    // store's share negative); ajax-forms opens the dialog, so no toast / field errors here.
    if (options.silent || (status === 422 && payload?.confirm)) {
        return;
    }

    switch (true) {
        case status === 401: {
            notify.warning(payload.message || t('http.unauthenticated'));
            const target = payload.redirect || document.documentElement.dataset.loginUrl;
            setTimeout(() => (target ? window.location.assign(target) : window.location.reload()), 800);
            break;
        }
        case status === 403:
            notify.error(payload.message || t('http.forbidden'));
            break;
        case status === 419:
            notify.warning(t('http.session_expired'));
            setTimeout(() => window.location.reload(), 1500);
            break;
        case status === 422:
            if (options.form) {
                showErrors(options.form, payload.errors);
            }
            notify.error(payload.message || t('http.validation'));
            break;
        case status === 429:
            notify.warning(t('http.throttled', { seconds: response.headers.get('Retry-After') ?? '60' }));
            break;
        case status >= 500:
            notify.error(t('http.server_error'));
            break;
        default:
            notify.error(payload.message || t('http.server_error'));
    }
}

/**
 * @param {string} method
 * @param {string} url
 * @param {object} [options] { data, headers, form, signal, silent, followRedirect=true, toast=true }
 */
export async function request(method, url, options = {}) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...csrfHeader(),
        ...localeHeader(),
        ...(options.headers ?? {}),
    };

    let finalMethod = method.toUpperCase();
    let data = options.data;

    // Laravel method spoofing so multipart PUT/PATCH work.
    if (data instanceof FormData && !['GET', 'POST'].includes(finalMethod)) {
        data.append('_method', finalMethod);
        finalMethod = 'POST';
    }

    if (options.form) {
        clearErrors(options.form);
    }

    let response;

    try {
        response = await fetch(url, {
            method: finalMethod,
            headers,
            body: finalMethod === 'GET' ? undefined : buildBody(data, headers),
            credentials: 'same-origin',
            signal: options.signal,
        });
    } catch (error) {
        if (error?.name !== 'AbortError' && !options.silent) {
            notify.error(t('http.network_error'));
        }
        throw error;
    }

    const payload = await parse(response);

    if (!response.ok) {
        handleFailure(response.status, payload, response, options);
        throw new HttpError(response.status, payload, response);
    }

    const navigates = Boolean(payload?.redirect) && options.followRedirect !== false && !isHashOnlyMove(payload.redirect);

    if (options.toast !== false && payload?.message && !options.silent) {
        // RQA-VEN-013: shown on the page the redirect opens (it would be lost here).
        if (navigates) {
            queueToast('success', payload.message);
        } else {
            notify.success(payload.message);
        }
    }

    if (payload?.redirect && options.followRedirect !== false) {
        window.location.assign(payload.redirect);
    }

    return payload;
}

/** A redirect that only changes the #hash does not load a new page. */
const isHashOnlyMove = (target) => {
    try {
        const next = new URL(target, window.location.href);
        const here = window.location;

        return next.hash !== '' && next.origin === here.origin && next.pathname === here.pathname && next.search === here.search;
    } catch {
        return false;
    }
};

const withQuery = (url, params) => {
    if (!params) {
        return url;
    }

    const query = new URLSearchParams(params).toString();

    return query ? `${url}${url.includes('?') ? '&' : '?'}${query}` : url;
};

export const http = {
    request,
    get: (url, params, options = {}) => request('GET', withQuery(url, params), options),
    post: (url, data, options = {}) => request('POST', url, { ...options, data }),
    put: (url, data, options = {}) => request('PUT', url, { ...options, data }),
    patch: (url, data, options = {}) => request('PATCH', url, { ...options, data }),
    delete: (url, data, options = {}) => request('DELETE', url, { ...options, data }),
};

export default http;
