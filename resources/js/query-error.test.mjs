import {test} from 'node:test';
import assert from 'node:assert/strict';
import {fallbackReference, errorMessage} from './query-error.js';

// The 404 body ScriptureController sends for /bible/?reference=Notabook+99
const bookNotInBible = {
    success: false,
    data: {error: 'Bible, ESV, does not contain Notabook.', error_code: 'book_not_in_bible'},
};

test('falls back to the default reference for a book the Bible lacks', () => {
    assert.equal(fallbackReference(bookNotInBible, 'Notabook 99', 'JHN 1'), 'JHN 1');
});

test('never falls back from the default reference itself', () => {
    assert.equal(fallbackReference(bookNotInBible, 'JHN 1', 'JHN 1'), null);
});

test('does not fall back for other errors', () => {
    const bibleNotFound = {success: false, data: {error: 'Bible version not found or contains no books.', error_code: 'bible_not_found'}};
    assert.equal(fallbackReference(bibleNotFound, 'JHN 1', 'JHN 1'), null);
    assert.equal(fallbackReference(bibleNotFound, 'ROM 2', 'JHN 1'), null);
    assert.equal(fallbackReference(new TypeError('Failed to fetch'), 'ROM 2', 'JHN 1'), null);
    assert.equal(fallbackReference(undefined, 'ROM 2', 'JHN 1'), null);
});

test('reads the message from each error shape, never undefined', () => {
    assert.equal(errorMessage(bookNotInBible, 'x'), 'Bible, ESV, does not contain Notabook.');
    assert.equal(errorMessage({code: 'rest_no_route', message: 'No route was found.'}, 'x'), 'No route was found.');
    assert.equal(errorMessage({success: false, data: {message: 'Invalid request.'}}, 'x'), 'Invalid request.');
    assert.equal(errorMessage(new TypeError('Failed to fetch'), 'x'), 'Failed to fetch');
    assert.equal(errorMessage({success: false, data: {}}, 'Something went wrong.'), 'Something went wrong.');
    assert.equal(errorMessage(undefined, 'Something went wrong.'), 'Something went wrong.');
});
