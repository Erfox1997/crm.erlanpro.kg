import i18n from '../i18n';

const TECHNICAL = /^(axioserror|network error|failed to fetch|load failed|networkerror|timeout of \d+ms exceeded|request failed with status code \d+)/i;

export function isQuietError(error) {
    const name = String(error?.name || '');
    const code = String(error?.code || '');

    return ['NotAllowedError', 'NotFoundError', 'NotReadableError', 'AbortError', 'CanceledError', 'PermissionDeniedError'].includes(name)
        || code === 'ERR_CANCELED';
}

export function isNetworkError(error) {
    if (!error || isQuietError(error)) {
        return false;
    }

    const message = String(error.message || '');
    const code = String(error.code || '');

    return (Boolean(error.isAxiosError) && !error.response)
        || code === 'ERR_NETWORK'
        || code === 'ECONNABORTED'
        || message === 'Network Error'
        || /^failed to fetch$/i.test(message)
        || /^load failed$/i.test(message)
        || /networkerror/i.test(message);
}

export function readableError(error, fallback) {
    if (isNetworkError(error)) {
        return i18n.global.t('common.network');
    }

    const server = error?.response?.data?.message;
    if (typeof server === 'string' && server.trim() && !TECHNICAL.test(server.trim())) {
        return server.trim();
    }

    const message = String(error?.message || '').trim();
    if (message && !TECHNICAL.test(message) && !message.includes('\n    at ')) {
        return message;
    }

    return fallback;
}
