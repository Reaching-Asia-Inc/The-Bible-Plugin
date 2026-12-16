/**
 * How the reader handles a failed scripture request. Kept free of stores and
 * the DOM so it can be tested with node --test.
 *
 * The fetcher (nanostore/fetch-state.js) throws the response's JSON body for
 * a non-2xx response, so `error` is usually a plain object, e.g. a 404:
 * {success: false, data: {error: "Bible, ESV, does not contain Notabook.",
 * error_code: "book_not_in_bible"}}; or a WP_Error body ({code, message}); or
 * an Error when the request itself failed.
 */

/**
 * The reference to show instead, when the requested book isn't in the Bible
 * (the same fallback as for a reference the reader can't parse), or null.
 * Never falls back from the default itself, so it can't loop.
 *
 * @param {*} error
 * @param {string} reference The reference that failed.
 * @param {string} defaultReference
 * @returns {string|null}
 */
export const fallbackReference = (error, reference, defaultReference) => {
    const code = error?.data?.error_code ?? error?.error_code;

    if (code !== 'book_not_in_bible' || !defaultReference || reference === defaultReference) {
        return null;
    }

    return defaultReference;
};

/**
 * A readable message for a failed request: the server's message when there
 * is one, otherwise the fallback. Never undefined.
 *
 * @param {*} error
 * @param {string} fallback
 * @returns {string}
 */
export const errorMessage = (error, fallback) => {
    const candidates = [
        error?.data?.error,
        error?.data?.message,
        error?.error,
        error?.message,
        typeof error === 'string' ? error : null,
    ];

    return candidates.find((message) => typeof message === 'string' && message.trim() !== '') ?? fallback;
};
