/**
 * Registers the bundled icons (icons-data.js) with <iconify-icon>, so it
 * renders them from memory and never fetches from api.iconify.design.
 */
import {addIcon} from 'iconify-icon';
import {ICONS} from './icons-data.js';

Object.entries(ICONS).forEach(([name, body]) => {
    addIcon(name, {body, width: 24, height: 24});
});
