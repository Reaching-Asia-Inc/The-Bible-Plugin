import {atom} from 'nanostores';

function queryParam(paramName, fallbackValue = '') {
    const searchParams = new URLSearchParams(window.location.search);
    let initialValue = fallbackValue;
    if (searchParams.has(paramName)) {
        initialValue = searchParams.get(paramName);
    }
    const $store = atom(initialValue);
    let replaceHistory = false;

    $store.subscribe((value, oldValue) => {
        updateUrl(paramName, value); // Update URL based on new value
    })

    // Same as set(), but replaces the current history entry instead of adding
    // one, for a value that stands in for one that can't be shown (so Back
    // doesn't return to the value that was replaced).
    $store.replace = (value) => {
        replaceHistory = true;
        try {
            $store.set(value);
        } finally {
            replaceHistory = false;
        }
    }

    function writeHistory(searchParams) {
        const url = `${window.location.origin}${window.location.pathname}?${searchParams.toString()}`;
        if (replaceHistory) {
            history.replaceState({}, '', url);
        } else {
            history.pushState({}, '', url);
        }
    }

    function updateUrl(paramName, paramValue) {
        const searchParams = new URLSearchParams(window.location.search);
        const current = searchParams.get(paramName);

        if (!paramValue) {
            if (current !== null) {
                searchParams.delete(paramName);
                writeHistory(searchParams);
            }
            return;
        }

        if (current !== paramValue) {
            searchParams.set(paramName, paramValue);
            writeHistory(searchParams);
        }
    }

    function updateFromQuery() {
        const searchParams = new URLSearchParams(window.location.search);
        $store.set(searchParams.get(paramName) || fallbackValue);
    }

    updateFromQuery(); // Call initially to set from query string
    window.onpopstate = updateFromQuery;

    return $store;
}

export {queryParam};
