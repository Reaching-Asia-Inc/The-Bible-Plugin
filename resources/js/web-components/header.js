import {css, html, nothing} from "@spectrum-web-components/base";
import {customElement, property} from "lit/decorators.js";
import {TBPElement} from "./base.js";
import {withStores} from "@nanostores/lit";
import {$query} from "../stores/query.js";
import {$bookName} from "../stores/book.js";
import {$chapter} from "../stores/chapter.js";
import {$fullScreen} from "../stores/full-screen.js";
import {$message} from "../stores/message.js"

@customElement('tbp-header')
export class Header extends withStores(TBPElement, [$query, $bookName, $chapter, $message, $fullScreen]) {
    @property({type: String}) text = '';

    static get styles() {
        return [
            super.styles,
            css`
                :host {
                    display: block;
                    margin-bottom: var(--spectrum-global-dimension-size-200);
                    width: 100%;
                    container: tbp-header / inline-size;
                }

                /* Shown instead of the toolbar's passage tab when the reader is
                   narrow: there the Books, language, play and share controls
                   squeeze the tab down to "Joh". */
                .passage-label {
                    display: none;
                    font-size: var(--spectrum-global-dimension-font-size-200, 16px);
                    font-weight: 700;
                    padding: var(--spectrum-global-dimension-size-100, 8px) 0;
                }

                @container tbp-header (max-width: 640px) {
                    .passage-label {
                        display: block;
                    }

                    sp-top-nav-item.passage {
                        display: none;
                    }
                }

                sp-top-nav-item {
                    max-width: var(--tbp-header-item-max-width, 120px);
                    overflow: hidden;
                    text-overflow: ellipsis;
                    white-space: nowrap;
                }

                sp-top-nav {
                    max-width: var(--wp--style--global--wide-size, 1200px);
                    margin: 0 auto;
                }

                #message {
                    position: fixed;
                    right: var(--spectrum-global-dimension-size-400);
                    bottom: var(--spectrum-global-dimension-size-400);
                    z-index: var(--tbp-message-z-index, 10000);
                }
            `
        ];
    }

    /**
     * "John 1", or only what is known so far (never "undefined 1").
     * @returns {string}
     */
    get passageLabel() {
        return [$bookName.get(), $bookName.get() ? $chapter.get() : null].filter(Boolean).join(" ");
    }

    render() {
        const {loading} = $query.get();
        const isFullScreen = $fullScreen.get();

        return html`

            ${loading ? nothing : html`<div class="passage-label">${this.passageLabel}</div>`}
            <sp-top-nav size="m" style="${isFullScreen ? '--tbp-header-item-max-width: none' : ''}">
                <sp-top-nav-item class="passage" size="m" title="${this.passageLabel}">
                    ${loading ? html`
                        <sp-progress-circle
                                size="s"
                                label="Loading bible..."
                                indeterminate
                        ></sp-progress-circle>` : this.passageLabel}
                </sp-top-nav-item>
                ${this.renderMessage()}
                <div style="margin-inline-start: auto; display: flex; align-items: center;">
                  <tbp-bible-menu></tbp-bible-menu>
                </div>
            </sp-top-nav>
        `
    }

    renderMessage() {
        if (!$message.get()) {
            return nothing;
        }
        return html`
            <div id="message">
                <sp-toast open variant="positive"
                          timeout="6000"
                          .key="${$message.get()}" size="s">
                    ${$message.get()}
                </sp-toast>
            </div>
        `
    }
}
