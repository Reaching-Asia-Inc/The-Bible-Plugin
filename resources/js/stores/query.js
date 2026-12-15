// store/posts.ts
import {__} from "../helpers.js";
import {fetchState} from '../nanostore/fetch-state.js';
import {$bible, $bibleAbbr} from "./bible.js";
import {$book, $bookId} from "./book.js";
import {$chapter} from "./chapter.js";
import {$reference} from './reference.js';
import {$media} from "./media.js";
import {$language, $languageId, $languageIso} from "./language.js";
import {$selectedLanguage, $selectedBible} from "./settings.js";
import {$error} from "./error.js";
import {apiUrl} from "../helpers.js";
import {decodeEntities} from "../decode-entities.js";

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
        $error.set(decodeEntities(error.message))
        return;
    }

    if (data.error) {
        $error.set(decodeEntities(data.error))
        return;
    }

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
