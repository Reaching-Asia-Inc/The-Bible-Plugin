// store/posts.ts
import {__} from "../helpers.js";
import {fetchState} from '../nanostore/fetch-state.js';
import {$bible, $bibleAbbr} from "./bible.js";
import {$book, $bookId} from "./book.js";
import {$chapter} from "./chapter.js";
import {$reference, DEFAULT_REFERENCE} from './reference.js';
import {$media} from "./media.js";
import {$language, $languageId, $languageIso} from "./language.js";
import {$selectedLanguage, $selectedBible} from "./settings.js";
import {$error} from "./error.js";
import {apiUrl} from "../helpers.js";
import {decodeEntities} from "../decode-entities.js";
import {fallbackReference, errorMessage} from "../query-error.js";

let endpoint = apiUrl('scripture')
if (!endpoint.includes('?')) {
    endpoint += '?'
} else {
    endpoint += '&'
}

export const $query = fetchState([endpoint, 'reference=', $reference, '&language=', $selectedLanguage, '&bible=', $selectedBible, '&video=', true]);
$query.listen((response) => {
    const {loading, data: body, error} = response;
    const data = body?.data ?? body;

    if (loading) {
        return;
    }

    if (error) {
        // A book this Bible doesn't have: show the default passage instead,
        // as for a reference the reader can't parse.
        const fallback = fallbackReference(error, $reference.get(), DEFAULT_REFERENCE)
        if (fallback) {
            // Replace the failed entry, so Back doesn't return to it and retry.
            $reference.replace(fallback)
            return;
        }
        $error.set(decodeEntities(errorMessage(error, __('Something went wrong. Please try again.'))))
        return;
    }

    if (data.error) {
        $error.set(decodeEntities(data.error))
        return;
    }

    // A request succeeded: drop any error from an earlier one.
    $error.set('')

    $bible.set(data.bible ?? {});
    $bibleAbbr.set(data.bible.abbr ?? '');
    $book.set(data.book ?? {});
    $bookId.set(data.book.id ?? '');
    $chapter.set(data.chapter ?? '');
    $language.set(data.language);
    $languageId.set(data.language.id);
    $languageIso.set(data.language.iso);
    $media.set(data.media ?? {})
});
