import {test} from 'node:test';
import assert from 'node:assert/strict';
import {decodeEntities} from './decode-entities.js';

test('decodes what esc_html / esc_attr produce', () => {
    assert.equal(
        decodeEntities('Bible, ESV, does not contain &quot;&gt;.'),
        'Bible, ESV, does not contain ">.'
    );
    assert.equal(decodeEntities('Cantique d&#039;Anne'), "Cantique d'Anne");
    assert.equal(decodeEntities('a &amp; b &lt;c&gt; &#x27;d&#X27;'), "a & b <c> 'd'");
});

test('decodes once, not repeatedly', () => {
    assert.equal(decodeEntities('&amp;quot;'), '&quot;');
});

test('leaves unknown entities, bare ampersands and non-strings alone', () => {
    assert.equal(decodeEntities('&bogus; & &#0;'), '&bogus; & &#0;');
    assert.equal(decodeEntities('John 3:16'), 'John 3:16');
    assert.equal(decodeEntities(undefined), undefined);
    assert.equal(decodeEntities(null), null);
});
