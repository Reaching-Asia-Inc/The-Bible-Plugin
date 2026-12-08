/**
 * Verse text comes from outside the plugin (Bible Brains, or a USX upload whose
 * entities decode to markup), so it is never rendered as live HTML. A few inline
 * formatting tags are kept, without their attributes; any other tag is dropped
 * but its text is kept, and nothing in it ever runs.
 */
export const VERSE_ALLOWED_TAGS = ["b", "strong", "i", "em"];

/**
 * Turns verse text into a DocumentFragment that is safe to render.
 *
 * The text is parsed with DOMParser, which builds an inert document: scripts
 * don't run and images don't load there (so an `onerror` never fires). Only
 * text and the allowed tags are copied out of it into the live document.
 *
 * @param {string} text - The verse text, possibly containing markup.
 * @param {Document} doc - The document to build the fragment in.
 * @return {DocumentFragment} The sanitized verse.
 */
export const sanitizeVerse = (text, doc = document) => {
  const fragment = doc.createDocumentFragment();
  if (text === null || text === undefined || text === "") {
    return fragment;
  }

  const parsed = new DOMParser().parseFromString(`<body>${String(text)}</body>`, "text/html");
  copySafe(parsed.body, fragment, doc);
  return fragment;
};

const DROPPED_WITH_CONTENT = ["script", "style", "template", "noscript", "iframe", "object", "embed"];

const copySafe = (from, to, doc) => {
  for (const node of from.childNodes) {
    if (node.nodeType === Node.TEXT_NODE) {
      to.appendChild(doc.createTextNode(node.textContent));
      continue;
    }
    if (node.nodeType !== Node.ELEMENT_NODE) {
      continue;
    }
    const tag = node.tagName.toLowerCase();
    if (DROPPED_WITH_CONTENT.includes(tag)) {
      continue;
    }
    if (VERSE_ALLOWED_TAGS.includes(tag)) {
      const copy = doc.createElement(tag);
      copySafe(node, copy, doc);
      to.appendChild(copy);
    } else {
      copySafe(node, to, doc);
    }
  }
};
