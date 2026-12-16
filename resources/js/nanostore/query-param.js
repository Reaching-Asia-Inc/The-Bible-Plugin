import {atom} from 'nanostores';

function queryParam(paramName, fallbackValue = '') {
    const searchParams = new URLSearchParams(window.location.search);
    let initialValue = fallbackValue;
    if (searchParams.has(paramName)) {
        initialValue = searchParams.get(paramName);
    }
    const $store = atom(initialValue);
    let replaceNext = false;

    $store.subscribe((value, oldValue) => {
        updateUrl(paramName, value); // Update URL based on new value
    })

    // Same as set(), but replaces the current history entry instead of adding
    // one, for a value that stands in for one that can't be shown (so Back
    // doesn't return to the value that was replaced). When called from inside
    // a nanostores listener, set() is queued and the URL subscriber runs after
    // this returns, so the choice is left for updateUrl to take, not scoped to
    // this call.
    $store.replace = (value) => {
        if ($store.get() === value) {
            return;
        }
        replaceNext = true;
        $store.set(value);
    }

    function writeHistory(searchParams, replace) {
        const url = `${window.location.origin}${window.location.pathname}?${searchParams.toString()}`;
        if (replace) {
            history.replaceState({}, '', url);
        } else {
            history.pushState({}, '', url);
        }
    }

    function updateUrl(paramName, paramValue) {
        const searchParams = new URLSearchParams(window.location.search);
        const current = searchParams.get(paramName);
        const replace = replaceNext;
        replaceNext = false;

        if (!paramValue) {
            if (current !== null) {
                searchParams.delete(paramName);
                writeHistory(searchParams, replace);
            }
            return;
        }

        if (current !== paramValue) {
            searchParams.set(paramName, paramValue);
            writeHistory(searchParams, replace);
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
