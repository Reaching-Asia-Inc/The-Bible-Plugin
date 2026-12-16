/**
 * Decodes the HTML entities WordPress's escaping functions produce
 * (esc_html, esc_attr: &amp; &lt; &gt; &quot; &#039; and other numeric
 * entities), in a single pass.
 *
 * REST error messages are escaped on the server, because the same messages
 * are also printed into shortcode HTML. Front-end code that shows them as
 * text (Lit's ${...} or textContent, never as HTML) decodes them first, so a
 * reference like "Cantique d'Anne" doesn't read "Cantique d&#039;Anne".
 *
 * The result is plain text: render it as text only.
 *
 * @param {*} text
 * @returns {*} The decoded string, or the value unchanged if it isn't one.
 */
const NAMED = {amp: '&', lt: '<', gt: '>', quot: '"', apos: "'", nbsp: ' '};

export const decodeEntities = (text) => {
    if (typeof text !== 'string' || !text.includes('&')) {
        return text;
    }

    return text.replace(/&(#x[0-9a-f]+|#[0-9]+|[a-z]+);/gi, (entity, name) => {
        if (name[0] === '#') {
            const code = name[1] === 'x' || name[1] === 'X'
                ? parseInt(name.slice(2), 16)
                : parseInt(name.slice(1), 10);

            return code > 0 && code <= 0x10ffff ? String.fromCodePoint(code) : entity;
        }

        return NAMED[name.toLowerCase()] ?? entity;
    });
};
