/*!
 * rivet-core - @version 3.0.0-alpha.9
 *
 * Copyright (C) 2018 The Trustees of Indiana University
 * SPDX-License-Identifier: BSD-3-Clause
 */
const K = typeof Promise == "function" ? Promise : function(n) {
  let t = [], e = 0, s;
  return n((a) => {
    s = a, e = 1, t.splice(0).forEach(r);
  }), { then: r };
  function r(a) {
    return e ? setTimeout(a, 0, s) : t.push(a), this;
  }
}, v = !0, T = !1, C = "querySelectorAll";
function z(n) {
  this.observe(n, { subtree: v, childList: v });
}
const U = (n, t, e) => {
  const s = (a, h, o, c, m) => {
    for (let g = 0, { length: l } = a; g < l; g++) {
      const d = a[g];
      (m || C in d) && (c ? h.has(d) || (h.add(d), o.delete(d), n(d, c)) : o.has(d) || (o.add(d), h.delete(d), n(d, c)), m || s(d[C]("*"), h, o, c, v));
    }
  }, r = new (e || MutationObserver)((a) => {
    for (let h = /* @__PURE__ */ new Set(), o = /* @__PURE__ */ new Set(), c = 0, { length: m } = a; c < m; c++) {
      const { addedNodes: g, removedNodes: l } = a[c];
      s(l, h, o, T, T), s(g, h, o, v, T);
    }
  });
  return r.add = z, r.add(t || document), r;
}, D = "querySelectorAll", { document: V, Element: M, MutationObserver: Z, Set: j, WeakMap: Q } = self, O = (n) => D in n, { filter: S } = [], X = (n) => {
  const t = new Q(), e = (l) => {
    for (let d = 0, { length: b } = l; d < b; d++)
      t.delete(l[d]);
  }, s = () => {
    const l = m.takeRecords();
    for (let d = 0, { length: b } = l; d < b; d++)
      h(S.call(l[d].removedNodes, O), !1), h(S.call(l[d].addedNodes, O), !0);
  }, r = (l) => l.matches || l.webkitMatchesSelector || l.msMatchesSelector, a = (l, d) => {
    let b;
    if (d)
      for (let p, R = r(l), A = 0, { length: W } = o; A < W; A++)
        R.call(l, p = o[A]) && (t.has(l) || t.set(l, new j()), b = t.get(l), b.has(p) || (b.add(p), n.handle(l, d, p)));
    else t.has(l) && (b = t.get(l), t.delete(l), b.forEach((p) => {
      n.handle(l, d, p);
    }));
  }, h = (l, d = !0) => {
    for (let b = 0, { length: p } = l; b < p; b++)
      a(l[b], d);
  }, { query: o } = n, c = n.root || V, m = U(a, c, Z), { attachShadow: g } = M.prototype;
  return g && (M.prototype.attachShadow = function(l) {
    const d = g.call(this, l);
    return m.add(d), d;
  }), o.length && h(c[D](o)), { drop: e, flush: s, observer: m, parse: h };
}, { create: y, keys: Y } = Object, k = /* @__PURE__ */ new WeakMap(), G = /* @__PURE__ */ new Set(), E = [], w = {}, f = {}, J = (n, t) => {
  for (let e = k.get(t), s = 0, { length: r } = n; s < r; s++) {
    const { target: a, attributeName: h, oldValue: o } = n[s], c = a.getAttribute(h);
    e.attributeChanged(h, o, c);
  }
}, tt = (n, t, e, s) => {
  const r = y(s, { element: { enumerable: !0, value: n } });
  for (let h = 0, { length: o } = e; h < o; h++)
    n.addEventListener(e[h].t, r, e[h].o);
  t.set(n, r), r.init && r.init();
  const { observedAttributes: a } = s;
  if (a) {
    const h = new MutationObserver(J);
    h.observe(n, {
      attributes: !0,
      attributeOldValue: !0,
      attributeFilter: a.map((o) => (n.hasAttribute(o) && r.attributeChanged(
        o,
        null,
        n.getAttribute(o)
      ), o))
    }), k.set(h, r);
  }
  return r;
}, { flush: et, parse: it } = X({
  query: E,
  handle(n, t, e) {
    const { m: s, l: r, o: a } = w[e], h = s.get(n) || tt(n, s, r, a), o = t ? "connected" : "disconnected";
    o in h && h[o]();
  }
}), st = (n, t) => {
  if (-1 < E.indexOf(n))
    throw new Error("duplicated: " + n);
  et();
  const e = [], s = y(null);
  for (let r = Y(t), a = 0, { length: h } = r; a < h; a++) {
    const o = r[a];
    if (/^on/.test(o) && !/Options$/.test(o)) {
      const c = t[o + "Options"] || !1, m = o.toLowerCase();
      let g = m.slice(2);
      e.push({ t: g, o: c }), s[g] = o, m !== o && (g = o.slice(2, 3).toLowerCase() + o.slice(3), s[g] = o, e.push({ t: g, o: c }));
    }
  }
  e.length && (t.handleEvent = function(r) {
    this[s[r.type]](r);
  }), E.push(n), w[n] = { m: /* @__PURE__ */ new WeakMap(), l: e, o: t }, it(document.querySelectorAll(n)), nt(n), G.has(n) || f[n]._();
}, nt = (n) => {
  if (!(n in f)) {
    let t, e = new K((s) => {
      t = s;
    });
    f[n] = { _: t, $: e };
  }
  return f[n].$;
}, u = {
  up: 38,
  down: 40,
  left: 37,
  right: 39,
  tab: 9,
  escape: 27,
  home: 36,
  end: 35
}, I = "rvt", _ = !0;
class i {
  /****************************************************************************
   * Initializes all current and future instances of the component that are
   * added to the DOM.
   *
   * @static
   ***************************************************************************/
  static initAll() {
    this.init(this.selector);
  }
  /****************************************************************************
   * Initializes a specific component instance with the given selector.
   *
   * @static
   * @param {string} selector - CSS selector of component to initialize
   * @returns {HTMLElement} The initialized component
   ***************************************************************************/
  static init(t) {
    return st(t, this.methods), document.querySelector(t);
  }
  /****************************************************************************
   * Gets the component's CSS selector.
   *
   * @abstract
   * @static
   * @returns {string} The CSS selector
   ***************************************************************************/
  static get selector() {
  }
  /****************************************************************************
   * Gets the component's methods.
   *
   * @abstract
   * @static
   * @returns {Object} The component's methods
   ***************************************************************************/
  static get methods() {
  }
  /****************************************************************************
   * Binds the given method to the component DOM element.
   *
   * @static
   * @param {Component} self - Component instance
   * @param {string} name - Method name
   * @param {Function} method - Method to bind
   ***************************************************************************/
  static bindMethodToDOMElement(t, e, s) {
    Object.defineProperty(t.element, e, {
      value: s.bind(t),
      writable: !1
    });
  }
  /****************************************************************************
   * Dispatches a custom browser event.
   *
   * @static
   * @param {string} eventName - Event name
   * @param {HTMLElement} element - Event target
   * @param {Object?} detail - Optional event details
   * @returns {boolean} Event success or failure
   ***************************************************************************/
  static dispatchCustomEvent(t, e, s = {}) {
    const r = new CustomEvent(`${I}${t}`, {
      bubbles: !0,
      cancelable: !0,
      detail: s
    });
    return e.dispatchEvent(r);
  }
  /****************************************************************************
   * Dispatches a "component added" browser event.
   *
   * @static
   * @param {HTMLElement} element - New component DOM element
   * @returns {boolean} Event success or failure
   ***************************************************************************/
  static dispatchComponentAddedEvent(t) {
    return this.dispatchCustomEvent("ComponentAdded", document, {
      component: t
    });
  }
  /****************************************************************************
   * Dispatches a "component removed" browser event.
   *
   * @static
   * @param {HTMLElement} element - Removed component DOM element
   * @returns {boolean} Event success or failure
   ***************************************************************************/
  static dispatchComponentRemovedEvent(t) {
    return this.dispatchCustomEvent("ComponentRemoved", document, {
      component: t
    });
  }
  /****************************************************************************
   * Watches the component's DOM and updates references to child elements
   * if the DOM changes. Accepts an optional callback to perform additional
   * updates to the component on DOM change.
   *
   * @static
   * @param {Object} self - Component instance
   * @param {Function} callback - Optional callback
   ***************************************************************************/
  static watchForDOMChanges(t, e = null) {
    t.observer = new MutationObserver((s, r) => {
      t._initElements(), e && e();
    }), t.observer.observe(t.element, { childList: !0, subtree: !0 });
  }
  /****************************************************************************
   * Stop watching the component's DOM for changes.
   *
   * @static
   * @param {Object} self - Component instance
   ***************************************************************************/
  static stopWatchingForDOMChanges(t) {
    t.observer.disconnect();
  }
  /****************************************************************************
   * Watches the component for resize events. Accepts a callback to perform
   * additional updates to the component on resize.
   *
   * @static
   * @param {Object} self - Component instance
   * @param {Function} callback - Callback
   ***************************************************************************/
  static watchForResize(t, e) {
    t.resizeObserver = new ResizeObserver((s) => {
      e(s);
    }), t.resizeObserver.observe(t.element);
  }
  /****************************************************************************
   * Watches the document body for resize events. Accepts a callback to
   * perform additional updates to the component on document body resize.
   *
   * @static
   * @param {Object} self - Component instance
   * @param {Function} callback - Callback
   ***************************************************************************/
  static watchForDocumentResize(t, e) {
    const s = document.querySelector("body");
    t.resizeObserver = new ResizeObserver((r) => {
      e(r);
    }), t.resizeObserver.observe(s);
  }
  /****************************************************************************
   * Stop watching the component for resize events.
   *
   * @static
   * @param {Object} self - Component instance
   ***************************************************************************/
  static stopWatchingForResize(t) {
    t.resizeObserver.disconnect();
  }
  /****************************************************************************
   * Generates a random unique ID for a component's data attributes. Rivet
   * components and their child elements are automatically assigned IDs if the
   * developer does not manually specify one in the markup.
   *
   * @static
   * @returns {string} Unique ID
   ***************************************************************************/
  static generateUniqueId() {
    return I + "-" + Math.random().toString(20).substr(2, 12);
  }
  /****************************************************************************
   * Sets the given element attribute if no value was already specified in the
   * component's markup.
   *
   * @static
   * @param {HTMLElement} element - Element to set attribute on
   * @param {string} attribute - Attribute name
   * @param {string} value - Attribute value
   ***************************************************************************/
  static setAttributeIfNotSpecified(t, e, s) {
    t.getAttribute(e) || t.setAttribute(e, s);
  }
}
class x extends i {
  /****************************************************************************
   * Gets the accordion's CSS selector.
   *
   * @static
   * @returns {string} The CSS selector
   ***************************************************************************/
  static get selector() {
    return "[data-rvt-accordion]";
  }
  /****************************************************************************
   * Gets an object containing the methods that should be attached to the
   * component's root DOM element. Used by wicked-elements to initialize a DOM
   * element with Web Component-like behavior.
   *
   * @static
   * @returns {Object} Object with component methods
   ***************************************************************************/
  static get methods() {
    return {
      /************************************************************************
       * Initializes the accordion.
       ***********************************************************************/
      init() {
        this._initSelectors(), this._initElements(), this._initAttributes(), this._setInitialPanelStates(), i.bindMethodToDOMElement(this, "open", this.open), i.bindMethodToDOMElement(this, "close", this.close);
      },
      /************************************************************************
       * Initializes accordion child element selectors.
       *
       * @private
       ***********************************************************************/
      _initSelectors() {
        this.triggerAttribute = "data-rvt-accordion-trigger", this.panelAttribute = "data-rvt-accordion-panel", this.triggerSelector = `[${this.triggerAttribute}]`, this.panelSelector = `[${this.panelAttribute}]`;
      },
      /************************************************************************
       * Initializes accordion child elements.
       *
       * @private
       ***********************************************************************/
      _initElements() {
        this.triggers = Array.from(
          this.element.querySelectorAll(this.triggerSelector)
        ), this.panels = Array.from(
          this.element.querySelectorAll(this.panelSelector)
        );
      },
      /************************************************************************
       * Initializes accordion attributes.
       *
       * @private
       ***********************************************************************/
      _initAttributes() {
        this._assignComponentElementIds(), this._setTriggerButtonTypeAttributes();
      },
      /************************************************************************
       * Assigns random IDs to the accordion component's child elements if
       * IDs were not already specified in the markup.
       *
       * @private
       ***********************************************************************/
      _assignComponentElementIds() {
        this._assignTriggerIds(), this._assignPanelIds();
      },
      /************************************************************************
       * Assigns a random ID to each trigger.
       *
       * @private
       ***********************************************************************/
      _assignTriggerIds() {
        this.triggers.forEach((t) => {
          const e = i.generateUniqueId();
          i.setAttributeIfNotSpecified(
            t,
            this.triggerAttribute,
            e
          ), i.setAttributeIfNotSpecified(t, "id", `${e}-label`);
        });
      },
      /************************************************************************
       * Assigns a random ID to each panel.
       *
       * @private
       ***********************************************************************/
      _assignPanelIds() {
        const t = this.panels.length;
        for (let e = 0; e < t; e++) {
          const s = this.triggers[e], r = this.panels[e], a = s.getAttribute(this.triggerAttribute);
          i.setAttributeIfNotSpecified(
            r,
            this.panelAttribute,
            a
          ), i.setAttributeIfNotSpecified(r, "id", a), i.setAttributeIfNotSpecified(
            r,
            "aria-labelledby",
            `${a}-label`
          );
        }
      },
      /************************************************************************
       * Adds `type="button"` to each trigger's button element.
       *
       * @private
       ***********************************************************************/
      _setTriggerButtonTypeAttributes() {
        this.triggers.forEach((t) => {
          i.setAttributeIfNotSpecified(t, "type", "button");
        });
      },
      /************************************************************************
       * Sets the initial state of the accordion's panels.
       *
       * @private
       ***********************************************************************/
      _setInitialPanelStates() {
        this._shouldOpenAllPanels() ? this._openAllPanels() : this._setPanelDefaultStates();
      },
      /************************************************************************
       * Returns true if all panels should be opened when the component is
       * added to the DOM.
       *
       * @private
       * @returns {boolean} Panels should be opened
       ***********************************************************************/
      _shouldOpenAllPanels() {
        return this.element.hasAttribute("data-rvt-accordion-open-all");
      },
      /************************************************************************
       * Opens all panels.
       *
       * @private
       ***********************************************************************/
      _openAllPanels() {
        this.panels.forEach((t) => {
          this.open(t.getAttribute(this.panelAttribute), _);
        });
      },
      /************************************************************************
       * Sets the default open/closed state for each panel based on the ARIA
       * attributes set by the developer.
       *
       * @private
       ***********************************************************************/
      _setPanelDefaultStates() {
        this.panels.forEach((t) => {
          this._panelShouldBeOpen(t) ? this.open(t.getAttribute(this.panelAttribute), _) : this.close(
            t.getAttribute(this.panelAttribute),
            _
          );
        });
      },
      /************************************************************************
       * Returns true if the given panel element should be opened on page load.
       *
       * @private
       * @param {HTMLElement} panel - Panel DOM element
       * @returns {boolean} Panel should be opened
       ***********************************************************************/
      _panelShouldBeOpen(t) {
        return t.hasAttribute("data-rvt-accordion-panel-init");
      },
      /************************************************************************
       * Called when the accordion is added to the DOM.
       ***********************************************************************/
      connected() {
        i.dispatchComponentAddedEvent(this.element), i.watchForDOMChanges(this);
      },
      /************************************************************************
       * Called when the accordion is removed from the DOM.
       ***********************************************************************/
      disconnected() {
        i.dispatchComponentRemovedEvent(this.element), i.stopWatchingForDOMChanges(this);
      },
      /************************************************************************
       * Handles click events broadcast to the accordion.
       *
       * @param {Event} event - Click event
       ***********************************************************************/
      onClick(t) {
        this._eventOriginatedInsideTrigger(t) && (this._setTriggerToToggle(t), this._triggerToToggleIsOpen() ? this.close(this.triggerToToggleId) : this.open(this.triggerToToggleId));
      },
      /************************************************************************
       * Returns true if the given event originated inside one of the
       * accordion's panel triggers.
       *
       * @private
       * @param {Event} event - Event
       * @returns {boolean} Event originated inside panel trigger
       ***********************************************************************/
      _eventOriginatedInsideTrigger(t) {
        return t.target.closest(this.triggerSelector);
      },
      /************************************************************************
       * Sets references to the panel trigger to be toggled by the given click
       * event. These references are used by other click handler submethods.
       *
       * @private
       * @param {Event} event - Click event
       ***********************************************************************/
      _setTriggerToToggle(t) {
        this.triggerToToggle = t.target.closest(this.triggerSelector), this.triggerToToggleId = this.triggerToToggle.getAttribute(
          this.triggerAttribute
        );
      },
      /************************************************************************
       * Returns true if the panel trigger to toggle is already open.
       *
       * @private
       * @returns {boolean} Click originated inside panel trigger
       ***********************************************************************/
      _triggerToToggleIsOpen() {
        return this.triggerToToggle.getAttribute("aria-expanded") === "true";
      },
      /************************************************************************
       * Handles keydown events broadcast to the accordion.
       *
       * @param {Event} event - Keydown event
       ***********************************************************************/
      onKeydown(t) {
        if (this._eventOriginatedInsideTrigger(t))
          switch (this._setNeighboringTriggerIndexes(t), t.keyCode) {
            case u.up:
              t.preventDefault(), this._focusPreviousTrigger();
              break;
            case u.down:
              t.preventDefault(), this._focusNextTrigger();
              break;
            case u.home:
              this._focusFirstTrigger();
              break;
            case u.end:
              this._focusLastTrigger();
              break;
          }
      },
      /************************************************************************
       * Sets the indexes of the panel trigger before and after the one from
       * which the given keydown event originated. Used to determine which
       * panel trigger should receive focus when the up and down arrow keys
       * are pressed.
       *
       * @private
       * @param {Event} event - Keydown event
       ***********************************************************************/
      _setNeighboringTriggerIndexes(t) {
        const e = t.target.closest(this.triggerSelector);
        this.previousTriggerIndex = this.triggers.indexOf(e) - 1, this.nextTriggerIndex = this.triggers.indexOf(e) + 1;
      },
      /************************************************************************
       * Moves focus to the panel trigger before the one that currently has
       * focus. If focus is currently on the first trigger, move focus to the
       * last trigger.
       *
       * @private
       ***********************************************************************/
      _focusPreviousTrigger() {
        this.triggers[this.previousTriggerIndex] ? this.triggers[this.previousTriggerIndex].focus() : this.triggers[this.triggers.length - 1].focus();
      },
      /************************************************************************
       * Moves focus to the panel trigger after the one that currently has
       * focus. If focus is currently on the last trigger, move focus to the
       * first trigger.
       *
       * @private
       ***********************************************************************/
      _focusNextTrigger() {
        this.triggers[this.nextTriggerIndex] ? this.triggers[this.nextTriggerIndex].focus() : this.triggers[0].focus();
      },
      /************************************************************************
       * Moves focus to the first panel trigger.
       *
       * @private
       ***********************************************************************/
      _focusFirstTrigger() {
        this.triggers[0].focus();
      },
      /************************************************************************
       * Moves focus to the last panel trigger.
       *
       * @private
       ***********************************************************************/
      _focusLastTrigger() {
        this.triggers[this.triggers.length - 1].focus();
      },
      /************************************************************************
       * Opens the panel with the given data-rvt-accordion-panel ID value.
       *
       * @param {string} childMenuId - Panel ID
       * @param {boolean} suppressEvent - Suppress open event
       ***********************************************************************/
      open(t, e = !1) {
        if (this._setPanelToOpen(t), !this._panelToOpenExists()) {
          console.warn(`No such accordion panel '${t}' in open()`);
          return;
        }
        !e && !this._eventDispatched("AccordionOpened", this.panelToOpen) || this._openPanel();
      },
      /************************************************************************
       * Sets references to the panel to be opened. These references are used
       * by other submethods.
       *
       * @private
       * @param {string} panelId - Panel ID
       ***********************************************************************/
      _setPanelToOpen(t) {
        this.triggerToOpen = this.element.querySelector(
          `[${this.triggerAttribute} = "${t}"]`
        ), this.panelToOpen = this.element.querySelector(
          `[${this.panelAttribute} = "${t}"]`
        );
      },
      /************************************************************************
       * Returns true if the panel to open actually exists in the DOM.
       *
       * @private
       * @returns {boolean} Panel to open exists
       ***********************************************************************/
      _panelToOpenExists() {
        return this.panelToOpen;
      },
      /************************************************************************
       * Expands the accordion panel to be opened.
       *
       * @private
       ***********************************************************************/
      _openPanel() {
        this.triggerToOpen.setAttribute("aria-expanded", "true"), this.panelToOpen.removeAttribute("hidden");
      },
      /************************************************************************
       * Closes the panel with the given data-rvt-accordion-panel ID value.
       *
       * @param {string} childMenuId - Panel ID
       * @param {boolean} suppressEvent - Suppress close event
       ***********************************************************************/
      close(t, e = !1) {
        if (this._setPanelToClose(t), !this._panelToCloseExists()) {
          console.warn(`No such accordion panel '${t}' in close()`);
          return;
        }
        !e && !this._eventDispatched("AccordionClosed", this.panelToClose) || this._closePanel();
      },
      /************************************************************************
       * Sets references to the panel to be closed. These references are used
       * by other submethods.
       *
       * @private
       * @param {string} panelId - Panel ID
       ***********************************************************************/
      _setPanelToClose(t) {
        this.triggerToClose = this.element.querySelector(
          `[${this.triggerAttribute} = "${t}"]`
        ), this.panelToClose = this.element.querySelector(
          `[${this.panelAttribute} = "${t}"]`
        );
      },
      /************************************************************************
       * Returns true if the panel to close actually exists in the DOM.
       *
       * @private
       * @returns {boolean} Panel to close exists
       ***********************************************************************/
      _panelToCloseExists() {
        return this.panelToClose;
      },
      /************************************************************************
       * Collapses the accordion panel to be closed.
       *
       * @private
       ***********************************************************************/
      _closePanel() {
        this.triggerToClose.setAttribute("aria-expanded", "false"), this.panelToClose.setAttribute("hidden", "");
      },
      /************************************************************************
       * Returns true if the custom event with the given name was successfully
       * dispatched.
       *
       * @private
       * @param {string} name - Event name
       * @param {HTMLElement} panel - Panel DOM element toggled by event
       * @returns {boolean} Event successfully dispatched
       ***********************************************************************/
      _eventDispatched(t, e) {
        return i.dispatchCustomEvent(t, this.element, {
          panel: e
        });
      }
    };
  }
}
class B extends i {
  /****************************************************************************
   * Gets the alert's CSS selector.
   *
   * @static
   * @returns {string} The CSS selector
   ***************************************************************************/
  static get selector() {
    return "[data-rvt-alert]";
  }
  /****************************************************************************
   * Gets an object containing the methods that should be attached to the
   * component's root DOM element. Used by wicked-elements to initialize a DOM
   * element with Web Component-like behavior.
   *
   * @static
   * @returns {Object} Object with component methods
   ***************************************************************************/
  static get methods() {
    return {
      /************************************************************************
       * Initializes the alert.
       ***********************************************************************/
      init() {
        this._initSelectors(), this._initElements(), i.bindMethodToDOMElement(this, "dismiss", this.dismiss);
      },
      /************************************************************************
       * Initializes alert child element selectors.
       *
       * @private
       ***********************************************************************/
      _initSelectors() {
        this.closeButtonAttribute = "data-rvt-alert-close", this.closeButtonSelector = `[${this.closeButtonAttribute}]`;
      },
      /************************************************************************
       * Initializes alert child elements.
       *
       * @private
       ***********************************************************************/
      _initElements() {
        this.closeButton = this.element.querySelector(this.closeButtonSelector);
      },
      /************************************************************************
       * Called when the alert is added to the DOM.
       ***********************************************************************/
      connected() {
        i.dispatchComponentAddedEvent(this.element);
      },
      /************************************************************************
       * Called when the alert is removed from the DOM.
       ***********************************************************************/
      disconnected() {
        i.dispatchComponentRemovedEvent(this.element);
      },
      /************************************************************************
       * Handles click events broadcast to the alert.
       *
       * @param {Event} event - Click event
       ***********************************************************************/
      onClick(t) {
        this._clickOriginatedInsideCloseButton(t) && this.dismiss();
      },
      /************************************************************************
       * Returns true if the given click event originated inside the
       * alert's close button.
       *
       * @private
       * @param {Event} event - Click event
       * @returns {boolean} Click originated inside content area
       ***********************************************************************/
      _clickOriginatedInsideCloseButton(t) {
        return this.closeButton && this.closeButton.contains(t.target);
      },
      /************************************************************************
       * Dismisses the alert.
       ***********************************************************************/
      dismiss() {
        this._dismissEventDispatched() && this.element.remove();
      },
      /************************************************************************
       * Returns true if the custom "dismiss" event was successfully
       * dispatched.
       *
       * @private
       * @returns {boolean} Event successfully dispatched
       ***********************************************************************/
      _dismissEventDispatched() {
        return i.dispatchCustomEvent(
          "AlertDismissed",
          this.element
        );
      }
    };
  }
}
class P extends i {
  /****************************************************************************
   * Gets the dialog's CSS selector.
   *
   * @static
   * @returns {string} The CSS selector
   ***************************************************************************/
  static get selector() {
    return "[data-rvt-dialog]";
  }
  /****************************************************************************
   * Gets an object containing the methods that should be attached to the
   * component's root DOM element. Used by wicked-elements to initialize a DOM
   * element with Web Component-like behavior.
   *
   * @static
   * @returns {Object} Object with component methods
   ***************************************************************************/
  static get methods() {
    return {
      /************************************************************************
       * Initializes the dialog.
       ***********************************************************************/
      init() {
        this._initSelectors(), this._initElements(), this._initProperties(), this._initAttributes(), this._makeDialogFirstElementInBody(), this._bindExternalEventHandlers(), i.bindMethodToDOMElement(this, "open", this.open), i.bindMethodToDOMElement(this, "close", this.close), i.bindMethodToDOMElement(
          this,
          "focusTrigger",
          this.focusTrigger
        ), i.bindMethodToDOMElement(this, "focusDialog", this.focusDialog);
      },
      /************************************************************************
       * Initializes dialog child element selectors.
       *
       * @private
       ***********************************************************************/
      _initSelectors() {
        this.dialogAttribute = "data-rvt-dialog", this.mountElementAttribute = "data-rvt-dialog-mount", this.triggerAttribute = "data-rvt-dialog-trigger", this.closeButtonAttribute = "data-rvt-dialog-close", this.modalAttribute = "data-rvt-dialog-modal", this.disablePageInteractionAttribute = "data-rvt-dialog-disable-page-interaction", this.mountElementSelector = `[${this.mountElementAttribute}]`, this.triggerSelector = `[${this.triggerAttribute}]`, this.closeButtonSelector = `[${this.closeButtonAttribute}]`;
      },
      /************************************************************************
       * Initializes dialog child elements.
       *
       * @private
       ***********************************************************************/
      _initElements() {
        const t = this.element.getAttribute(this.dialogAttribute), e = document.querySelector(this.mountElementSelector);
        this.mountElement = e ?? document.body, this.triggerButtons = Array.from(
          document.querySelectorAll(
            `[${this.triggerAttribute} = "${t}"]`
          )
        ), this.closeButtons = Array.from(
          this.element.querySelectorAll(this.closeButtonSelector)
        ), this.lastClickedTriggerButton = null;
      },
      /************************************************************************
       * Initializes dialog state properties.
       *
       * @private
       ***********************************************************************/
      _initProperties() {
        this.id = this.element.getAttribute("id"), this.isOpen = !1, this.isModal = this.element.hasAttribute(this.modalAttribute);
      },
      /************************************************************************
       * Initializes dialog attributes.
       *
       * @private
       ***********************************************************************/
      _initAttributes() {
        this.isModal && this.element.setAttribute("aria-modal", "true");
      },
      /************************************************************************
       * Rearranges the DOM so that the dialog becomes the first element in
       * the document body (or app container div in the case of a frontend
       * framework like React). This rearrangement of the DOM is required for
       * accessibility reasons.
       *
       * @private
       ***********************************************************************/
      _makeDialogFirstElementInBody() {
        this.mountElement.insertBefore(
          this.element,
          this.mountElement.firstElementChild
        );
      },
      /************************************************************************
       * Binds the dialog instance to handler methods for relevant events that
       * originate outside the component's root DOM element.
       *
       * @private
       ***********************************************************************/
      _bindExternalEventHandlers() {
        this._onTriggerClick = this._onTriggerClick.bind(this), this._onDocumentClick = this._onDocumentClick.bind(this);
      },
      /************************************************************************
       * Called when the dialog is added to the DOM.
       ***********************************************************************/
      connected() {
        i.dispatchComponentAddedEvent(this.element), i.watchForDOMChanges(this), this._addTriggerEventHandlers(), this._addDocumentEventHandlers(), this._shouldBeOpenByDefault() && this.open();
      },
      /************************************************************************
       * Returns true if the dialog should be open on page load.
       *
       * @private
       * @returns {boolean} Dialog should be open
       ***********************************************************************/
      _shouldBeOpenByDefault() {
        return this.element.hasAttribute("data-rvt-dialog-open-on-init");
      },
      /************************************************************************
       * Adds event handlers for the trigger button. The trigger button event
       * handlers must be set manually rather than using onClick because the
       * trigger button exists outside the dialog component's root DOM element.
       *
       * @private
       ***********************************************************************/
      _addTriggerEventHandlers() {
        this._hasTriggerButton() && this.triggerButtons.forEach((t) => {
          t.addEventListener("click", this._onTriggerClick, !1);
        });
      },
      /************************************************************************
       * Returns true if the dialog has an associated trigger button.
       *
       * @private
       * @returns {boolean} Dialog has trigger button
       ***********************************************************************/
      _hasTriggerButton() {
        return this.triggerButtons.length;
      },
      /************************************************************************
       * Adds event handlers to the document that are related to the dialog.
       *
       * @private
       ***********************************************************************/
      _addDocumentEventHandlers() {
        document.addEventListener("click", this._onDocumentClick, !1);
      },
      /************************************************************************
       * Called when the dialog is removed from the DOM.
       ***********************************************************************/
      disconnected() {
        i.dispatchComponentRemovedEvent(this.element), i.stopWatchingForDOMChanges(this), this._removeTriggerEventHandlers(), this._removeDocumentEventHandlers();
      },
      /************************************************************************
       * Removes trigger button event handlers.
       *
       * @private
       ***********************************************************************/
      _removeTriggerEventHandlers() {
        this._hasTriggerButton() && this.triggerButtons.forEach((t) => {
          t.removeEventListener("click", this._onTriggerClick, !1);
        });
      },
      /************************************************************************
       * Removes document event handlers related to the dialog.
       *
       * @private
       ***********************************************************************/
      _removeDocumentEventHandlers() {
        document.removeEventListener("click", this._onDocumentClick, !1);
      },
      /************************************************************************
       * Handles click events broadcast to the dialog. For click events related
       * to the trigger button and document, see the _onTriggerClick() and
       * _onDocumentClick() methods, respectively.
       *
       * @param {Event} event - Click event
       ***********************************************************************/
      onClick(t) {
        this._isOpen() && this._clickOriginatedInCloseButton(t) && this.close();
      },
      /************************************************************************
       * Returns true if the dialog is open.
       *
       * @private
       * @returns {boolean} Dialog is open
       ***********************************************************************/
      _isOpen() {
        return this.isOpen;
      },
      /************************************************************************
       * Returns true if the given click event originated inside one of the
       * dialog's "close" buttons.
       *
       * @private
       * @param {Event} event - Click event
       * @returns {boolean} Click originated inside close button
       ***********************************************************************/
      _clickOriginatedInCloseButton(t) {
        return t.target.closest(this.closeButtonSelector);
      },
      /************************************************************************
       * Handles click events broadcast to the dialog's trigger button.
       *
       * @private
       * @param {Event} event - Click event
       ***********************************************************************/
      _onTriggerClick(t) {
        this._setLastClickedTriggerButton(t), this._isOpen() ? this.close() : this.open();
      },
      /************************************************************************
       * Saves a reference to the last clicked trigger button.
       *
       * @private
       * @param {Event} event - Trigger button click event
       ***********************************************************************/
      _setLastClickedTriggerButton(t) {
        this.lastClickedTriggerButton = t.target.closest(
          this.triggerSelector
        );
      },
      /************************************************************************
       * Handles click events broadcast to the document that are related to
       * the dialog but did not originate inside the dialog itself.
       *
       * @private
       * @param {Event} event - Click event
       ***********************************************************************/
      _onDocumentClick(t) {
        this._clickOriginatedInsideDialogOrTrigger(t) || this._isOpen() && (this._shouldCloseOnClickOutside() || this.close());
      },
      /************************************************************************
       * Returns true if the given click event originated inside the dialog or
       * dialog trigger button.
       *
       * @private
       * @param {Event} event - Click event
       * @returns {boolean} Click originated inside dialog or trigger button
       ***********************************************************************/
      _clickOriginatedInsideDialogOrTrigger(t) {
        return t.target.closest(this.triggerSelector) || t.composedPath().some((e) => e.dataset && "rvtDialog" in e.dataset);
      },
      /************************************************************************
       * Returns true if the dialog should close if the user clicks outside
       * of the dialog.
       *
       * @private
       * @returns {boolean} Dialog should close on click outside
       ***********************************************************************/
      _shouldCloseOnClickOutside() {
        return !this.isModal;
      },
      /************************************************************************
       * Handles keydown events broadcast to the dialog.
       *
       * @param {Event} event - Keydown event
       ***********************************************************************/
      onKeydown(t) {
        switch (t.keyCode) {
          case u.tab:
            this._setFocusableChildElements(), this._shiftKeyPressed(t) ? this._handleBackwardTab(t) : this._handleForwardTab(t);
            break;
          case u.escape:
            this._shouldCloseOnClickOutside() || this.close();
            break;
        }
      },
      /************************************************************************
       * Sets the dialog's list of focusable child elements.
       *
       * @private
       ***********************************************************************/
      _setFocusableChildElements() {
        this.focusableChildElements = this.element.querySelectorAll(
          'a[href], area[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled]), [tabindex="-1"]'
        ), this.focusableChildElements = Array.from(this.focusableChildElements), this.focusableChildElements = this.focusableChildElements.filter(
          (t) => t.clientHeight > 0
        ), this.firstFocusableChildElement = this.focusableChildElements[0], this.lastFocusableChildElement = this.focusableChildElements[this.focusableChildElements.length - 1];
      },
      /************************************************************************
       * Returns true if Shift was held during the given keydown event.
       *
       * @private
       * @param {Event} event - Keydown event
       * @returns {boolean} Shift key pressed
       ***********************************************************************/
      _shiftKeyPressed(t) {
        return t.shiftKey;
      },
      /************************************************************************
       * Handles the user tabbing backward through the dialog, trapping focus
       * within the dialog if necessary.
       *
       * @private
       * @param {Event} event - Keydown event
       ***********************************************************************/
      _handleBackwardTab(t) {
        this._shouldTrapBackwardTabFocus() && (t.preventDefault(), this.lastFocusableChildElement.focus());
      },
      /************************************************************************
       * Returns true if focus should be trapped to prevent the user from
       * tabbing backward out of the dialog.
       *
       * @private
       * @returns {boolean} Should trap backward tab focus
       ***********************************************************************/
      _shouldTrapBackwardTabFocus() {
        return document.activeElement === this.firstFocusableChildElement || document.activeElement === this.element;
      },
      /************************************************************************
       * Handles the user tabbing forward through the dialog, trapping focus
       * within the dialog if necessary.
       *
       * @private
       * @param {Event} event - Keydown event
       ***********************************************************************/
      _handleForwardTab(t) {
        this._shouldTrapForwardTabFocus() && (t.preventDefault(), this.firstFocusableChildElement.focus());
      },
      /************************************************************************
       * Returns true if focus should be trapped to prevent the user from
       * tabbing forward out of the dialog.
       *
       * @private
       * @returns {boolean} Dialog is dialog
       ***********************************************************************/
      _shouldTrapForwardTabFocus() {
        return document.activeElement === this.lastFocusableChildElement;
      },
      /************************************************************************
       * Opens the dialog.
       *
       * @param {boolean} suppressEvent - Suppress open event
       ***********************************************************************/
      open(t = !1) {
        this._isOpen() || !t && !this._eventDispatched("DialogOpened") || (this._setOpenState(), this.focusDialog(), this._shouldDisablePageInteraction() && this._disablePageInteraction());
      },
      /************************************************************************
       * Sets the dialog's state properties to represent it being open.
       *
       * @private
       ***********************************************************************/
      _setOpenState() {
        this.isOpen = !0, this.element.removeAttribute("hidden"), this.isModal && document.body.classList.add("rvt-dialog-prevent-scroll");
      },
      /************************************************************************
       * Moves focus to the dialog.
       ***********************************************************************/
      focusDialog() {
        this.element.focus();
      },
      /************************************************************************
       * Returns true if interaction should be disabled for page elements
       * behind the dialog.
       *
       * @private
       * @returns {boolean} Should disable page interaction
       ***********************************************************************/
      _shouldDisablePageInteraction() {
        return this.element.hasAttribute(this.disablePageInteractionAttribute);
      },
      /************************************************************************
       * Disables interaction with page elements behind the dialog.
       *
       * @private
       ***********************************************************************/
      _disablePageInteraction() {
        this._getDirectChildrenOfBodyExceptDialog().forEach((t) => {
          t.setAttribute("inert", ""), t.setAttribute("aria-hidden", "true");
        });
      },
      /************************************************************************
       * Returns an array of all current direct children of the document body
       * (or app container in the case of a frontend framework like React)
       * except for the dialog itself.
       *
       * @private
       * @returns {HTMLElement[]} Direct children of body
       ***********************************************************************/
      _getDirectChildrenOfBodyExceptDialog() {
        return Array.from(this.mountElement.children).filter(
          (e) => !e.hasAttribute(this.dialogAttribute)
        );
      },
      /************************************************************************
       * Closes the dialog.
       *
       * @param {boolean} suppressEvent - Suppress close event
       ***********************************************************************/
      close(t = !1) {
        this._isOpen() && (!t && !this._eventDispatched("DialogClosed") || (this._setClosedState(), this._shouldDisablePageInteraction() && this._enablePageInteraction(), this._hasTriggerButton() && this.focusTrigger()));
      },
      /************************************************************************
       * Sets the dialog's state properties to represent it being closed.
       *
       * @private
       ***********************************************************************/
      _setClosedState() {
        this.isOpen = !1, this.element.setAttribute("hidden", ""), document.body.classList.remove("rvt-dialog-prevent-scroll");
      },
      /************************************************************************
       * Enables interaction with page elements behind the dialog.
       *
       * @private
       ***********************************************************************/
      _enablePageInteraction() {
        this._getDirectChildrenOfBodyExceptDialog().forEach((t) => {
          t.removeAttribute("inert"), t.removeAttribute("aria-hidden");
        });
      },
      /************************************************************************
       * Moves focus to the dialog's trigger button.
       ***********************************************************************/
      focusTrigger() {
        if (!this._hasTriggerButton()) {
          console.warn(
            `Could not find a trigger button for dialog ID '${this.id}'`
          );
          return;
        }
        this.lastClickedTriggerButton && document.body.contains(this.lastClickedTriggerButton) ? this.lastClickedTriggerButton.focus() : this.triggerButtons[0].focus();
      },
      /************************************************************************
       * Returns true if the custom event with the given name was successfully
       * dispatched.
       *
       * @private
       * @param {string} name - Event name
       * @returns {boolean} Event successfully dispatched
       ***********************************************************************/
      _eventDispatched(t) {
        return i.dispatchCustomEvent(t, this.element);
      }
    };
  }
}
class $ extends i {
  /****************************************************************************
   * Gets the disclosure's CSS selector.
   *
   * @static
   * @returns {string} The CSS selector
   ***************************************************************************/
  static get selector() {
    return "[data-rvt-disclosure]";
  }
  /****************************************************************************
   * Gets an object containing the methods that should be attached to the
   * component's root DOM element. Used by wicked-elements to initialize a DOM
   * element with Web Component-like behavior.
   *
   * @static
   * @returns {Object} Object with component methods
   ***************************************************************************/
  static get methods() {
    return {
      /************************************************************************
       * Initializes the disclosure.
       ***********************************************************************/
      init() {
        this._initSelectors(), this._initElements(), this._initProperties(), this._setInitialDisclosureState(), this._removeIconFromTabOrder(), this._bindExternalEventHandlers(), i.bindMethodToDOMElement(this, "open", this.open), i.bindMethodToDOMElement(this, "close", this.close);
      },
      /************************************************************************
       * Initializes disclosure child element selectors.
       *
       * @private
       ***********************************************************************/
      _initSelectors() {
        this.toggleAttribute = "data-rvt-disclosure-toggle", this.targetAttribute = "data-rvt-disclosure-target", this.toggleSelector = `[${this.toggleAttribute}]`, this.targetSelector = `[${this.targetAttribute}]`;
      },
      /************************************************************************
       * Initializes disclosure child elements.
       *
       * @private
       ***********************************************************************/
      _initElements() {
        this.toggleElement = this.element.querySelector(this.toggleSelector), this.targetElement = this.element.querySelector(this.targetSelector);
      },
      /************************************************************************
       * Initializes disclosure state properties.
       *
       * @private
       ***********************************************************************/
      _initProperties() {
        this.isOpen = !1;
      },
      /************************************************************************
       * Sets the initial state of the disclosure.
       *
       * @private
       ***********************************************************************/
      _setInitialDisclosureState() {
        this._shouldBeOpenByDefault() && this.open(_);
      },
      /************************************************************************
       * Returns true if the disclosure should be open by default.
       *
       * @private
       ***********************************************************************/
      _shouldBeOpenByDefault() {
        return this.element.hasAttribute("data-rvt-disclosure-open-on-init");
      },
      /************************************************************************
       * Removes the arrow icon from the tab order.
       *
       * @private
       ***********************************************************************/
      _removeIconFromTabOrder() {
        const t = this.element.querySelector("svg");
        t && t.setAttribute("focusable", "false");
      },
      /************************************************************************
       * Binds the disclosure instance to handler methods for relevant events
       * that originate outside the component's root DOM element.
       *
       * @private
       ***********************************************************************/
      _bindExternalEventHandlers() {
        this._onDocumentClick = this._onDocumentClick.bind(this);
      },
      /************************************************************************
       * Called when the disclosure is added to the DOM.
       ***********************************************************************/
      connected() {
        i.dispatchComponentAddedEvent(this.element), this._shouldAddDocumentEventHandlers() && this._addDocumentEventHandlers();
      },
      /************************************************************************
       * Returns true if document event handlers should be added for this
       * disclosure instance.
       *
       * @private
       * @returns {boolean} Should add external event handlers
       ***********************************************************************/
      _shouldAddDocumentEventHandlers() {
        return this.element.hasAttribute("data-rvt-close-click-outside");
      },
      /************************************************************************
       * Adds event handlers to the document that are related to the
       * disclosure.
       *
       * @private
       ***********************************************************************/
      _addDocumentEventHandlers() {
        document.addEventListener("click", this._onDocumentClick, !1);
      },
      /************************************************************************
       * Called when the disclosure is removed from the DOM.
       ***********************************************************************/
      disconnected() {
        i.dispatchComponentRemovedEvent(this.element), this._removeDocumentEventHandlers();
      },
      /************************************************************************
       * Removes document event handlers related to the disclosure.
       *
       * @private
       ***********************************************************************/
      _removeDocumentEventHandlers() {
        document.removeEventListener("click", this._onDocumentClick, !1);
      },
      /************************************************************************
       * Opens the disclosure.
       *
       * @param {boolean} suppressEvent - Suppress open event
       ***********************************************************************/
      open(t = !1) {
        this._isDisabled() || !t && !this._eventDispatched("DisclosureOpened") || this._setOpenState();
      },
      /************************************************************************
       * Returns true if the disclosure toggle is disabled.
       *
       * @private
       * @returns {boolean} Disabled state
       ***********************************************************************/
      _isDisabled() {
        return this.toggleElement.hasAttribute("disabled");
      },
      /************************************************************************
       * Sets the disclosure's state properties to represent it being open.
       *
       * @private
       ***********************************************************************/
      _setOpenState() {
        this.toggleElement.setAttribute("aria-expanded", "true"), this.targetElement.removeAttribute("hidden"), this.isOpen = !0;
      },
      /************************************************************************
       * Closes the disclosure.
       *
       * @param {boolean} suppressEvent - Suppress open event
       ***********************************************************************/
      close(t = !1) {
        this._isOpen() && (!t && !this._eventDispatched("DisclosureClosed") || this._setClosedState());
      },
      /************************************************************************
       * Returns true if the disclosure is open.
       *
       * @private
       * @returns {boolean} Disclosure open state
       ***********************************************************************/
      _isOpen() {
        return this.isOpen;
      },
      /************************************************************************
       * Sets the disclosure's state properties to represent it being closed.
       *
       * @private
       ***********************************************************************/
      _setClosedState() {
        this.toggleElement.setAttribute("aria-expanded", "false"), this.targetElement.setAttribute("hidden", ""), this.isOpen = !1;
      },
      /************************************************************************
       * Returns true if the custom event with the given name was successfully
       * dispatched.
       *
       * @private
       * @param {string} name - Event name
       * @returns {boolean} Event successfully dispatched
       ***********************************************************************/
      _eventDispatched(t) {
        return i.dispatchCustomEvent(t, this.element);
      },
      /************************************************************************
       * Handles click events broadcast to the disclosure.
       *
       * @param {Event} event - Click event
       ***********************************************************************/
      onClick(t) {
        this._clickOriginatedInsideDisclosureToggle(t) && (this._isOpen() ? this.close() : this.open());
      },
      /************************************************************************
       * Returns true if the given click event originated inside the
       * disclosure's toggle element.
       *
       * @private
       * @param {Event} event - Click event
       * @returns {boolean} Click originated inside toggle element
       ***********************************************************************/
      _clickOriginatedInsideDisclosureToggle(t) {
        return this.toggleElement.contains(t.target);
      },
      /************************************************************************
       * Handles click events broadcast to the document that are related to
       * the disclosure but did not originate inside the disclosure itself.
       *
       * @param {Event} event - Click event
       ***********************************************************************/
      _onDocumentClick(t) {
        this._clickOriginatedOutsideDisclosure(t) && this._isOpen() && this.close();
      },
      /************************************************************************
       * Returns true if the click event originated inside the disclosure.
       *
       * @param {Event} event - Click event
       * @returns {boolean} Event originated outside disclosure
       ***********************************************************************/
      _clickOriginatedOutsideDisclosure(t) {
        return !this.element.contains(t.target);
      },
      /************************************************************************
       * Handles keydown events broadcast to the disclosure.
       *
       * @param {Event} event - Keydown event
       ***********************************************************************/
      onKeydown(t) {
        t.keyCode === u.escape && (this.close(), this.toggleElement.focus());
      }
    };
  }
}
class F extends i {
  /****************************************************************************
   * Gets the dropdown's CSS selector.
   *
   * @static
   * @returns {string} The CSS selector
   ***************************************************************************/
  static get selector() {
    return "[data-rvt-dropdown]";
  }
  /****************************************************************************
   * Gets an object containing the methods that should be attached to the
   * component's root DOM element. Used by wicked-elements to initialize a DOM
   * element with Web Component-like behavior.
   *
   * @static
   * @returns {Object} Object with component methods
   ***************************************************************************/
  static get methods() {
    return {
      /************************************************************************
       * Initializes the dropdown.
       ***********************************************************************/
      init() {
        this._initSelectors(), this._initElements(), this._initMenuItems(), this._initAttributes(), this._initProperties(), this._removeIconFromTabOrder(), this._bindExternalEventHandlers(), i.bindMethodToDOMElement(this, "open", this.open), i.bindMethodToDOMElement(this, "close", this.close);
      },
      /************************************************************************
       * Initializes dropdown child element selectors.
       *
       * @private
       ***********************************************************************/
      _initSelectors() {
        this.toggleAttribute = "data-rvt-dropdown-toggle", this.menuAttribute = "data-rvt-dropdown-menu", this.toggleSelector = `[${this.toggleAttribute}]`, this.menuSelector = `[${this.menuAttribute}]`;
      },
      /************************************************************************
       * Initializes dropdown child elements.
       *
       * @private
       ***********************************************************************/
      _initElements() {
        this.toggleElement = this.element.querySelector(this.toggleSelector), this.menuElement = this.element.querySelector(this.menuSelector);
      },
      /************************************************************************
       * Initializes a list of menu items in the dropdown.
       *
       * @private
       ***********************************************************************/
      _initMenuItems() {
        const t = 'a[href], area[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), button:not([disabled]), [tabindex="0"]';
        this.menuItems = Array.from(
          this.menuElement.querySelectorAll(t)
        ), this.firstMenuItem = this.menuItems[0], this.lastMenuItem = this.menuItems[this.menuItems.length - 1];
      },
      /************************************************************************
       * Initializes dropdown attributes.
       *
       * @private
       ***********************************************************************/
      _initAttributes() {
        this._assignComponentElementIds(), this._setAriaAttributes();
      },
      /************************************************************************
       * Assigns a random ID to the dropdown component if an ID was not
       * already specified in the markup.
       *
       * @private
       ***********************************************************************/
      _assignComponentElementIds() {
        const t = i.generateUniqueId();
        i.setAttributeIfNotSpecified(
          this.toggleElement,
          this.toggleAttribute,
          t
        ), i.setAttributeIfNotSpecified(
          this.menuElement,
          this.menuAttribute,
          t
        ), i.setAttributeIfNotSpecified(this.menuElement, "id", t);
      },
      /************************************************************************
       * Sets the dropdown component's ARIA attributes.
       *
       * @private
       ***********************************************************************/
      _setAriaAttributes() {
        this.toggleElement.setAttribute("aria-expanded", !1), this._isMenu() && (this.menuElement.setAttribute("role", "menu"), this.toggleElement.setAttribute("aria-haspopup", "menu"));
      },
      /************************************************************************
       * Determines if the dropdown is a menu for the purposes of ARIA
       * attributes.
       *
       * @private
       * @returns {boolean} Dropdown is menu
       ***********************************************************************/
      _isMenu() {
        return this.menuItems.some((t) => t.tagName != "A");
      },
      /************************************************************************
       * Initializes dropdown state properties.
       *
       * @private
       ***********************************************************************/
      _initProperties() {
        const t = "data-rvt-dropdown-open-on-hover";
        this.isOpen = !1, this.openOnHover = this.element.closest(`[${t}]`);
      },
      /************************************************************************
       * Removes the arrow icon from the tab order.
       *
       * @private
       ***********************************************************************/
      _removeIconFromTabOrder() {
        const t = this.element.querySelector("svg");
        t && t.setAttribute("focusable", "false");
      },
      /************************************************************************
       * Binds the dropdown instance to handler methods for relevant events
       * that originate outside the component's root DOM element.
       *
       * @private
       ***********************************************************************/
      _bindExternalEventHandlers() {
        this._onDocumentClick = this._onDocumentClick.bind(this), this.open = this.open.bind(this), this.close = this.close.bind(this);
      },
      /************************************************************************
       * Called when the dropdown is added to the DOM.
       ***********************************************************************/
      connected() {
        i.dispatchComponentAddedEvent(this.element), i.watchForDOMChanges(this, () => this._initMenuItems()), this._addDocumentEventHandlers(), this.openOnHover && this._addOpenOnHoverEventHandlers();
      },
      /************************************************************************
       * Adds event handlers to the document that are related to the dropdown.
       *
       * @private
       ***********************************************************************/
      _addDocumentEventHandlers() {
        document.addEventListener("click", this._onDocumentClick, !1);
      },
      /************************************************************************
       * Adds event handlers for opening/closing the dropdown on hover.
       *
       * @private
       ***********************************************************************/
      _addOpenOnHoverEventHandlers() {
        const t = this.openOnHover;
        t.addEventListener("mouseenter", this.open, !1), t.addEventListener("mouseleave", this.close, !1);
      },
      /************************************************************************
       * Called when the dropdown is removed from the DOM.
       ***********************************************************************/
      disconnected() {
        i.dispatchComponentRemovedEvent(this.element), i.stopWatchingForDOMChanges(this), this._removeDocumentEventHandlers(), this.openOnHover && this._removeOpenOnHoverEventHandlers();
      },
      /************************************************************************
       * Removes document event handlers related to the dropdown.
       *
       * @private
       ***********************************************************************/
      _removeDocumentEventHandlers() {
        document.removeEventListener("click", this._onDocumentClick, !1);
      },
      /************************************************************************
       * Removes event handlers for opening/closing the dropdown on hover.
       *
       * @private
       ***********************************************************************/
      _removeOpenOnHoverEventHandlers() {
        const t = this.openOnHover;
        t.removeEventListener("mouseenter", this.open, !1), t.removeEventListener("mouseleave", this.close, !1);
      },
      /************************************************************************
       * Opens the dropdown.
       ***********************************************************************/
      open() {
        this._toggleElementIsDisabled() || this._eventDispatched("DropdownOpened") && this._setOpenState();
      },
      /************************************************************************
       * Returns true if the dropdown is disabled.
       *
       * @private
       * @returns {boolean} Disabled state
       ***********************************************************************/
      _toggleElementIsDisabled() {
        return this.toggleElement.hasAttribute("disabled");
      },
      /************************************************************************
       * Sets the dropdown's state properties to represent it being open.
       *
       * @private
       ***********************************************************************/
      _setOpenState() {
        this.toggleElement.setAttribute("aria-expanded", "true"), this.menuElement.removeAttribute("hidden"), this.firstMenuItem.focus(), this.isOpen = !0;
      },
      /************************************************************************
       * Closes the dropdown.
       ***********************************************************************/
      close() {
        this._isOpen() && this._eventDispatched("DropdownClosed") && this._setClosedState();
      },
      /************************************************************************
       * Returns true if the dropdown is open.
       *
       * @private
       * @returns {boolean} Dropdown is open
       ***********************************************************************/
      _isOpen() {
        return this.isOpen;
      },
      /************************************************************************
       * Sets the dropdown's state properties to represent it being closed.
       *
       * @private
       ***********************************************************************/
      _setClosedState() {
        this.toggleElement.setAttribute("aria-expanded", "false"), this.menuElement.setAttribute("hidden", ""), this.isOpen = !1;
      },
      /************************************************************************
       * Returns true if the custom event with the given name was successfully
       * dispatched.
       *
       * @private
       * @param {string} name - Event name
       * @returns {boolean} Event successfully dispatched
       ***********************************************************************/
      _eventDispatched(t) {
        return i.dispatchCustomEvent(t, this.element);
      },
      /************************************************************************
       * Handles click events broadcast to the disclosure.
       *
       * @param {Event} event - Click event
       ***********************************************************************/
      onClick(t) {
        this._eventOriginatedInsideMenu(t) || this._eventOriginatedInsideHyperlink(t) || (this._isOpen() ? this.close() : this.open());
      },
      /************************************************************************
       * Returns true if the given event originated inside the dropdown's menu.
       *
       * @private
       * @param {Event} event - Event
       * @returns {boolean} Event originated inside menu
       ***********************************************************************/
      _eventOriginatedInsideMenu(t) {
        return this.menuElement.contains(t.target);
      },
      /************************************************************************
       * Returns true if the given event originated inside a hyperlink.
       *
       * @private
       * @param {Event} event - Event
       * @returns {boolean} Event originated inside hyperlink
       ***********************************************************************/
      _eventOriginatedInsideHyperlink(t) {
        return t.target.closest("a");
      },
      /************************************************************************
       * Handles click events broadcast to the document that are related to
       * the dropdown but did not originate inside the dropdown itself.
       *
       * @param {Event} event - Click event
       ***********************************************************************/
      _onDocumentClick(t) {
        this._clickOriginatedOutsideDropdown(t) && this._isOpen() && this.close();
      },
      /************************************************************************
       * Returns true if the click event originated outside the dropdown.
       *
       * @param {Event} event - Click event
       * @returns {boolean} Event originated outside dropdown
       ***********************************************************************/
      _clickOriginatedOutsideDropdown(t) {
        return !this.element.contains(t.target);
      },
      /************************************************************************
       * Handles keydown events broadcast to the dropdown.
       *
       * @param {Event} event - Keydown event
       ***********************************************************************/
      onKeydown(t) {
        switch (t.keyCode) {
          case u.escape:
            this._handleEscapeKey();
            break;
          case u.up:
            t.preventDefault(), this._handleUpKey(t);
            break;
          case u.down:
            t.preventDefault(), this._handleDownKey(t);
            break;
          case u.tab:
            this._handleTabKey(t);
            break;
        }
      },
      /************************************************************************
       * Handles the user pressing the Escape key.
       *
       * @private
       ***********************************************************************/
      _handleEscapeKey() {
        this.close(), this.toggleElement.focus();
      },
      /************************************************************************
       * Handles the user pressing the Up arrow key.
       *
       * @private
       * @param {Event} event - Keydown event
       ***********************************************************************/
      _handleUpKey(t) {
        t.preventDefault(), this._eventOriginatedInsideMenu(t) && this._focusPreviousMenuItem(t);
      },
      /************************************************************************
       * Moves focus to the previous menu item in response to the given
       * keydown event.
       *
       * @private
       * @param {Event} event - Keydown event
       ***********************************************************************/
      _focusPreviousMenuItem(t) {
        const e = this._getCurrentMenuItemIndex(t), s = this.menuItems[e - 1];
        if (!s && this.lastMenuItem !== void 0)
          return this.lastMenuItem.focus();
        s.focus();
      },
      /************************************************************************
       * Gets the index of a menu item interacted with by the user. Useful
       * when determining which menu items come before and after the item
       * just interacted with.
       *
       * @private
       * @param {Event} event - Keydown event
       * @return {number} index - Index of menu item interacted with
       ***********************************************************************/
      _getCurrentMenuItemIndex(t) {
        for (let e = 0; e < this.menuItems.length; e++)
          if (t.target == this.menuItems[e])
            return e;
      },
      /************************************************************************
       * Handles the user pressing the Down arrow key.
       *
       * @private
       * @param {Event} event - Keydown event
       ***********************************************************************/
      _handleDownKey(t) {
        t.preventDefault(), this._isOpen() || this.open(), this._eventOriginatedInsideMenu(t) ? this._focusNextMenuItem(t) : this.firstMenuItem.focus();
      },
      /************************************************************************
       * Moves focus to the next menu item in response to the given keydown
       * event.
       *
       * @private
       * @param {Event} event - Keydown event
       ***********************************************************************/
      _focusNextMenuItem(t) {
        const e = this._getCurrentMenuItemIndex(t), s = this.menuItems[e + 1];
        if (!s)
          return this.firstMenuItem.focus();
        s.focus();
      },
      /************************************************************************
       * Handles the user pressing the Down arrow key.
       *
       * @private
       * @param {Event} event - Keydown event
       ***********************************************************************/
      _handleTabKey(t) {
        this._eventOriginatedInsideMenu(t) && this._userTabbedOutOfLastMenuItem(t) && this.close();
      },
      /************************************************************************
       * Returns true if the user tabbed out of the last item in the dropdown
       * menu with the given keydown event.
       *
       * @private
       * @param {Event} event - Keydown event
       * @returns {boolean} User tabbed out of last menu item
       ***********************************************************************/
      _userTabbedOutOfLastMenuItem(t) {
        return document.activeElement == this.lastMenuItem && !t.shiftKey;
      }
    };
  }
}
class q extends i {
  /****************************************************************************
   * Gets the file input's CSS selector.
   *
   * @static
   * @returns {string} The CSS selector
   ***************************************************************************/
  static get selector() {
    return "[data-rvt-file-input]";
  }
  /****************************************************************************
   * Gets an object containing the methods that should be attached to the
   * component's root DOM element. Used by wicked-elements to initialize a DOM
   * element with Web Component-like behavior.
   *
   * @static
   * @returns {Object} Object with component methods
   ***************************************************************************/
  static get methods() {
    return {
      /************************************************************************
       * Initializes the file input.
       ***********************************************************************/
      init() {
        this._initSelectors(), this._initElements(), this._initProperties();
      },
      /************************************************************************
       * Initializes file input child element selectors.
       *
       * @private
       ***********************************************************************/
      _initSelectors() {
        this.inputElementAttribute = "data-rvt-file-input-button", this.previewElementAttribute = "data-rvt-file-input-preview", this.inputElementSelector = `[${this.inputElementAttribute}]`, this.previewElementSelector = `[${this.previewElementAttribute}]`;
      },
      /************************************************************************
       * Initializes file input child elements.
       *
       * @private
       ***********************************************************************/
      _initElements() {
        this.inputElement = this.element.querySelector(
          this.inputElementSelector
        ), this.previewElement = this.element.querySelector(
          this.previewElementSelector
        );
      },
      /************************************************************************
       * Initializes file input state properties.
       *
       * @private
       ***********************************************************************/
      _initProperties() {
        this.defaultPreviewText = this.previewElement.textContent;
      },
      /************************************************************************
       * Called when the file input is added to the DOM.
       ***********************************************************************/
      connected() {
        i.dispatchComponentAddedEvent(this.element);
      },
      /************************************************************************
       * Called when the file input is removed from the DOM.
       ***********************************************************************/
      disconnected() {
        i.dispatchComponentRemovedEvent(this.element);
      },
      /************************************************************************
       * Handles change events broadcast to the file input.
       *
       * @param {Event} event - Change event
       ***********************************************************************/
      onChange(t) {
        if (this._hasAttachedFiles()) {
          if (!this._attachEventDispatched())
            return;
          this._hasMultipleAttachedFiles() ? this._showNumberOfAttachedFiles() : this._showAttachedFilename();
        } else
          this._resetPreviewTextToDefault();
      },
      /************************************************************************
       * Returns true if any files are attached to the file input.
       *
       * @private
       * @returns {boolean} Has attached files
       ***********************************************************************/
      _hasAttachedFiles() {
        return this.inputElement.files.length > 0;
      },
      /************************************************************************
       * Returns true if the "file attached" custom event was successfully
       * dispatched.
       *
       * @private
       * @returns {boolean} Event successfully dispatched
       ***********************************************************************/
      _attachEventDispatched() {
        const t = Array.from(this.inputElement.files).map((s) => s.name);
        return i.dispatchCustomEvent(
          "FileAttached",
          this.element,
          { files: t }
        );
      },
      /************************************************************************
       * Returns true if more than one file is attached to the file input.
       *
       * @private
       * @returns {boolean} Has multiple attached files
       ***********************************************************************/
      _hasMultipleAttachedFiles() {
        return this.inputElement.files.length > 1;
      },
      /************************************************************************
       * Sets the file input preview text to show the number of attached files.
       *
       * @private
       ***********************************************************************/
      _showNumberOfAttachedFiles() {
        this.previewElement.textContent = this.inputElement.files.length + " files selected";
      },
      /************************************************************************
       * Sets the file input preview text to show the name of the attached
       * file.
       *
       * @private
       ***********************************************************************/
      _showAttachedFilename() {
        this.previewElement.textContent = this._getSanitizedFilename();
      },
      /************************************************************************
       * Sanitizes the name of the attached file for safe output.
       *
       * @private
       * @returns {string} Sanitized filename
       ***********************************************************************/
      _getSanitizedFilename() {
        return this.inputElement.files[0].name.replace(/[^\w\s.-]+/gi, "");
      },
      /************************************************************************
       * Resets the file input preview text to its default value.
       *
       * @private
       ***********************************************************************/
      _resetPreviewTextToDefault() {
        this.previewElement.textContent = this.defaultPreviewText;
      }
    };
  }
}
class rt extends i {
  /****************************************************************************
   * Gets the priority nav's CSS selector.
   *
   * @static
   * @returns {string} The CSS selector
   ***************************************************************************/
  static get selector() {
    return "[data-rvt-priority-nav]";
  }
  /****************************************************************************
   * Gets an object containing the methods that should be attached to the
   * component's root DOM element. Used by wicked-elements to initialize a DOM
   * element with Web Component-like behavior.
   *
   * @static
   * @returns {Object} Object with component methods
   ***************************************************************************/
  static get methods() {
    return {
      /************************************************************************
       * Initializes the priority nav.
       ***********************************************************************/
      init() {
        this._appendMoreMenuMarkup(), this._initSelectors(), this._initElements(), this._initProperties();
      },
      /************************************************************************
       * Initializes priority nav child element selectors.
       *
       * @private
       ***********************************************************************/
      _initSelectors() {
        this.linkListAttribute = "data-rvt-priority-nav-links", this.moreMenuAttribute = "data-rvt-priority-nav-more", this.moreLinksAttribute = "data-rvt-priority-nav-more-links", this.linkListSelector = `[${this.linkListAttribute}]`, this.moreMenuSelector = `[${this.moreMenuAttribute}]`, this.moreLinksSelector = `[${this.moreLinksAttribute}]`;
      },
      /************************************************************************
       * Appends markup for the "More" menu to the priority nav.
       *
       * @private
       ***********************************************************************/
      _appendMoreMenuMarkup() {
        const t = document.createElement("div");
        t.classList.add("rvt-header-menu__more", "rvt-dropdown"), t.setAttribute("data-rvt-dropdown", "priority-nav-dropdown"), t.setAttribute("data-rvt-priority-nav-more", !0);
        const e = document.createElement("button");
        e.setAttribute("data-rvt-dropdown-toggle", !0), e.innerHTML = '<span>More</span><svg aria-hidden="true" fill="currentColor" focusable="false" height="16" viewBox="0 0 16 16" width="16" xmlns="http://www.w3.org/2000/svg"><path d="M4 8a2 2 0 1 1-4 0 2 2 0 0 1 4 0Zm6 0a2 2 0 1 1-4 0 2 2 0 0 1 4 0Zm4 2a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z"></path></svg>';
        const s = document.createElement("div");
        s.classList.add(
          "rvt-dropdown__menu",
          "rvt-dropdown__menu--right"
        ), s.setAttribute("data-rvt-dropdown-menu", !0), s.setAttribute("hidden", !0);
        const r = document.createElement("ul");
        r.setAttribute(
          "data-rvt-priority-nav-more-links",
          !0
        ), t.appendChild(e), t.appendChild(s), s.appendChild(r), this.element.appendChild(t);
      },
      /************************************************************************
       * Initializes priority nav child elements.
       *
       * @private
       ***********************************************************************/
      _initElements() {
        this.linkList = this.element.querySelector(this.linkListSelector), this.navItems = Array.from(
          this.linkList.querySelectorAll(":scope > li")
        ), this.moreMenu = this.element.querySelector(this.moreMenuSelector), this.moreLinks = this.element.querySelector(this.moreLinksSelector);
      },
      /************************************************************************
       * Initializes priority nav state properties.
       *
       * @private
       ***********************************************************************/
      _initProperties() {
        this._resetAvailableWidth(), this._calculateBreakpoints();
      },
      /************************************************************************
       * Calculate the widths at which each nav item should be shown or moved
       * into the "More" menu.
       *
       * @private
       ***********************************************************************/
      _calculateBreakpoints() {
        let e = 0;
        this.breakpoints = this.navItems.map((s) => {
          const r = e + s.offsetWidth + 14;
          return e += s.offsetWidth + 14, { item: s, requiredWidth: r };
        });
      },
      /************************************************************************
       * Called when the priority nav is added to the DOM.
       ***********************************************************************/
      connected() {
        i.dispatchComponentAddedEvent(this.element), i.watchForResize(this, () => this._rearrange());
      },
      /************************************************************************
       * Called when the priority nav is removed from the DOM.
       ***********************************************************************/
      disconnected() {
        i.dispatchComponentRemovedEvent(this.element), i.stopWatchingForResize(this);
      },
      /************************************************************************
       * Rearrange the priority nav, with links that don't fit in the
       * container shifted into the "More" dropdown menu.
       *
       * @private
       ***********************************************************************/
      _rearrange() {
        this._resetMoreMenu(), this._resetAvailableWidth(), this._hideOverflowItems(), this._toggleMoreMenuVisibility();
      },
      /************************************************************************
       * Resets the content of the "More" dropdown menu.
       *
       * @private
       ***********************************************************************/
      _resetMoreMenu() {
        this.moreLinks.innerHTML = "";
      },
      /************************************************************************
       * Resets the available width property.
       *
       * @private
       ***********************************************************************/
      _resetAvailableWidth() {
        this.availableWidth = this.linkList.offsetWidth;
      },
      /************************************************************************
       * Steps through each navigation item and hides those that do not fit
       * into the "More" menu.
       *
       * @private
       ***********************************************************************/
      _hideOverflowItems() {
        this.navItems.forEach((t) => {
          this._resetNavItemVisibility(t), this._shouldMoveToMoreMenu(t) && this._moveNavItemToMoreMenu(t);
        });
      },
      /************************************************************************
       * Resets the visibility of the given nav item.
       *
       * @private
       * @param {Element} item - Nav item
       ***********************************************************************/
      _resetNavItemVisibility(t) {
        t.style.display = "";
      },
      /************************************************************************
       * Returns true if the given nav item should be moved into the "More"
       * menu because there is no room left for it in the priority nav element.
       *
       * @private
       * @param {Element} item - Nav item
       * @returns {boolean} Should move nav item to "More" menu
       ***********************************************************************/
      _shouldMoveToMoreMenu(t) {
        return this.breakpoints.find((s) => s.item === t).requiredWidth >= this.availableWidth;
      },
      /************************************************************************
       * Moves the given nav item into the "More" menu by cloning it into the
       * "More" menu dropdown and hiding the original nav item.
       *
       * @private
       * @param {Element} item - Nav item
       ***********************************************************************/
      _moveNavItemToMoreMenu(t) {
        const e = document.createElement("li");
        e.appendChild(t.cloneNode(!0)), this.moreLinks.appendChild(e), t.style.display = "none";
      },
      /************************************************************************
       * Toggles the visibility of the "More" menu.
       *
       * @private
       ***********************************************************************/
      _toggleMoreMenuVisibility() {
        this._moreMenuHasLinks() ? this._showMoreMenu() : this._hideMoreMenu();
      },
      /************************************************************************
       * Returns true if the "More" menu has links in it.
       *
       * @private
       * @returns {boolean} "More" menu has links
       ***********************************************************************/
      _moreMenuHasLinks() {
        return this.moreLinks.children.length > 0;
      },
      /************************************************************************
       * Shows the "More" menu.
       *
       * @private
       ***********************************************************************/
      _showMoreMenu() {
        this.moreMenu.style.display = "", this.moreMenu.removeAttribute("hidden");
      },
      /************************************************************************
       * Hides the "More" menu.
       *
       * @private
       ***********************************************************************/
      _hideMoreMenu() {
        this.moreMenu.style.display = "none", this.moreMenu.setAttribute("hidden", !0);
      }
    };
  }
}
function ot(n) {
  return parseInt(n) * 16;
}
class L extends i {
  /****************************************************************************
   * Gets the sidenav's CSS selector.
   *
   * @static
   * @returns {string} The CSS selector
   ***************************************************************************/
  static get selector() {
    return "[data-rvt-sidenav]";
  }
  /****************************************************************************
   * Gets an object containing the methods that should be attached to the
   * component's root DOM element. Used by wicked-elements to initialize a DOM
   * element with Web Component-like behavior.
   *
   * @static
   * @returns {Object} Object with component methods
   ***************************************************************************/
  static get methods() {
    return {
      /************************************************************************
       * Initializes the sidenav.
       ***********************************************************************/
      init() {
        this._initSelectors(), this._initElements(), this._initAttributes(), this._initProperties(), this._setInitialChildMenuStates(), this._createCollapsibleContainer(), i.bindMethodToDOMElement(this, "open", this.open), i.bindMethodToDOMElement(this, "close", this.close);
      },
      /************************************************************************
       * Initializes sidenav child element selectors.
       *
       * @private
       ***********************************************************************/
      _initSelectors() {
        this.toggleAttribute = "data-rvt-sidenav-toggle", this.childMenuAttribute = "data-rvt-sidenav-list", this.toggleSelector = `[${this.toggleAttribute}]`, this.childMenuSelector = `[${this.childMenuAttribute}]`;
      },
      /************************************************************************
       * Initializes sidenav child elements.
       *
       * @private
       ***********************************************************************/
      _initElements() {
        this.childMenuToggleButtons = Array.from(
          this.element.querySelectorAll(this.toggleSelector)
        ), this.childMenus = Array.from(
          this.element.querySelectorAll(this.childMenuSelector)
        );
      },
      /************************************************************************
       * Initializes sidenav attributes.
       *
       * @private
       ***********************************************************************/
      _initAttributes() {
        this._assignComponentElementIds();
      },
      /************************************************************************
       * Assigns random IDs to each toggle button and child menu if one was
       * not already provided in the markup.
       *
       * @private
       ***********************************************************************/
      _assignComponentElementIds() {
        this._assignToggleIds(), this._assignChildMenuIds();
      },
      /************************************************************************
       * Assigns a random ID to each toggle.
       *
       * @private
       ***********************************************************************/
      _assignToggleIds() {
        this.childMenuToggleButtons.forEach((t) => {
          i.setAttributeIfNotSpecified(
            t,
            this.toggleAttribute,
            i.generateUniqueId()
          );
        });
      },
      /************************************************************************
       * Assigns a random ID to each child menu.
       *
       * @private
       ***********************************************************************/
      _assignChildMenuIds() {
        const t = this.childMenus.length;
        for (let e = 0; e < t; e++) {
          const s = this.childMenuToggleButtons[e], r = this.childMenus[e], a = s.getAttribute(this.toggleAttribute);
          i.setAttributeIfNotSpecified(
            r,
            this.childMenuAttribute,
            a
          );
        }
      },
      /************************************************************************
       * Initializes sidenav state properties.
       *
       * @private
       ***********************************************************************/
      _initProperties() {
        const t = "data-rvt-sidenav-collapse-on-mobile", e = "--rvt-breakpoint-lg", s = getComputedStyle(document.documentElement);
        this.collapsible = this.element.hasAttribute(t), this.collapsible && (this.collapsed = !1, this.documentBody = document.querySelector("body"), this.defaultCollapseBreakpoint = s.getPropertyValue(e), this.collapseBreakpoint = this.element.getAttribute(t), this.collapseBreakpoint = this.collapseBreakpoint ? this.collapseBreakpoint : this.defaultCollapseBreakpoint, this.collapseBreakpoint = ot(this.collapseBreakpoint));
      },
      /************************************************************************
       * Sets the initial state of the sidenav's child menus.
       *
       * @private
       ***********************************************************************/
      _setInitialChildMenuStates() {
        this._shouldOpenAllChildMenus() ? this._openAllChildMenus() : this._setChildMenuDefaultStates();
      },
      /************************************************************************
       * Returns true if all child menus should be opened when the component
       * is added to the DOM.
       *
       * @private
       * @returns {boolean} Child menus should be opened
       ***********************************************************************/
      _shouldOpenAllChildMenus() {
        return this.element.hasAttribute("data-rvt-sidenav-open-all");
      },
      /************************************************************************
       * Opens all child menus.
       *
       * @private
       ***********************************************************************/
      _openAllChildMenus() {
        this.childMenuToggleButtons.forEach((t, e) => {
          t.setAttribute("aria-expanded", "true"), this.childMenus[e].removeAttribute("hidden");
        });
      },
      /************************************************************************
       * Sets the default open/closed state for each child menu based on
       * the ARIA attributes set by the developer.
       *
       * @private
       ***********************************************************************/
      _setChildMenuDefaultStates() {
        this.childMenuToggleButtons.forEach((t, e) => {
          t.getAttribute("aria-expanded") === "true" ? this.childMenus[e].removeAttribute("hidden") : (t.setAttribute("aria-expanded", "false"), this.childMenus[e].setAttribute("hidden", ""));
        });
      },
      /************************************************************************
       * Creates a container element into which the sidenav should be
       * "collapsed" on smaller screens.
       *
       * @private
       ***********************************************************************/
      _createCollapsibleContainer() {
        this.collapsible && (this._prependCollapsibleContainerElement(), this._addCollapsibleContainerEventListeners());
      },
      /************************************************************************
       * Inserts the collapsible container element at the top of the sidenav.
       *
       * @private
       ***********************************************************************/
      _prependCollapsibleContainerElement() {
        const t = document.createElement("template"), e = this.element.querySelector("#sidenav-label").textContent;
        t.innerHTML = `
          <button class="rvt-sidenav__mobile-toggle" data-rvt-sidebar-toggle="" aria-expanded="false" hidden>
            <span>${e}</span>
            <svg aria-hidden="true" fill="currentColor" focusable="false" height="16" viewBox="0 0 16 16" width="16" xmlns="http://www.w3.org/2000/svg"><path d="M15 4H1V2h14v2Zm0 5H1V7h14v2ZM1 14h14v-2H1v2Z"></path></svg>
          </button>
        `, this.collapsibleContainer = t.content.cloneNode(!0).firstElementChild, this.element.insertAdjacentElement(
          "beforebegin",
          this.collapsibleContainer
        );
      },
      /************************************************************************
       * Adds event listeners to the document for expanding/collapsing the
       * sidenav on mobile.
       *
       * @private
       ***********************************************************************/
      _addCollapsibleContainerEventListeners() {
        const t = this;
        document.addEventListener("click", (e) => {
          const s = e.target.closest(
            "[data-rvt-sidebar-toggle]"
          );
          s && (s.getAttribute("aria-expanded") === "false" ? (s.setAttribute("aria-expanded", "true"), t.element.removeAttribute("hidden")) : (s.setAttribute("aria-expanded", "false"), t.element.setAttribute("hidden", "")));
        });
      },
      /************************************************************************
       * Called when the sidenav is added to the DOM.
       ***********************************************************************/
      connected() {
        i.dispatchComponentAddedEvent(this.element), i.watchForDOMChanges(this), i.watchForDocumentResize(this, () => this._toggleCollapse());
      },
      /************************************************************************
       * Toggles the sidenav's collapsed state.
       *
       * @private
       ***********************************************************************/
      _toggleCollapse() {
        this.collapsible && (this._shouldCollapse() ? this._collapse() : this._expand());
      },
      /************************************************************************
       * Returns true if the sidenav should be collapsed into a disclosure.
       *
       * @private
       ***********************************************************************/
      _shouldCollapse() {
        return this.documentBody.offsetWidth <= this.collapseBreakpoint;
      },
      /************************************************************************
       * Collapses the sidenav into a disclosure menu on mobile.
       *
       * @private
       ***********************************************************************/
      _collapse() {
        this.element.setAttribute("hidden", !0), this.collapsibleContainer.style.display = "", this.collapsibleContainer.setAttribute("hidden", !1), this.collapsibleContainer.setAttribute("aria-expanded", !1);
      },
      /************************************************************************
       * Expands the sidenav to its full-size appearance on larger screens.
       *
       * @private
       ***********************************************************************/
      _expand() {
        this.element.removeAttribute("hidden"), this.collapsibleContainer.style.display = "none", this.collapsibleContainer.setAttribute("hidden", !0), this.collapsibleContainer.setAttribute("aria-expanded", !1);
      },
      /************************************************************************
       * Called when the sidenav is removed from the DOM.
       ***********************************************************************/
      disconnected() {
        i.dispatchComponentRemovedEvent(this.element), i.stopWatchingForDOMChanges(this);
      },
      /************************************************************************
       * Handles click events broadcast to the sidenav.
       *
       * @param {Event} event - Click event
       ***********************************************************************/
      onClick(t) {
        this._clickOriginatedInChildMenuToggleButton(t) && (this._setChildMenuToToggle(t), this._childMenuToToggleExists() && (this._childMenuToToggleIsOpen() ? this.close(this.childMenuToToggleId) : this.open(this.childMenuToToggleId)));
      },
      /************************************************************************
       * Returns true if the given click event originated inside one of the
       * sidenav's child menu toggle buttons.
       *
       * @private
       * @param {Event} event - Click event
       * @returns {boolean} Click originated inside child menu toggle button
       ***********************************************************************/
      _clickOriginatedInChildMenuToggleButton(t) {
        return t.target.closest(this.toggleSelector);
      },
      /************************************************************************
       * Sets references to the child menu to be toggled by the given click
       * event. These references are used by other click handler submethods.
       *
       * @private
       * @param {Event} event - Click event
       ***********************************************************************/
      _setChildMenuToToggle(t) {
        this.childMenuToToggleId = t.target.closest(
          this.toggleSelector
        ).dataset.rvtSidenavToggle, this.childMenuToToggle = this.element.querySelector(
          `[${this.childMenuAttribute} = "${this.childMenuToToggleId}"]`
        );
      },
      /************************************************************************
       * Returns true if the child menu to be toggled by a click event actually
       * exists in the DOM.
       *
       * @private
       * @returns {boolean} Child menu exists
       ***********************************************************************/
      _childMenuToToggleExists() {
        return this.childMenuToToggle && this.childMenuToToggle.getAttribute(this.childMenuAttribute) !== "";
      },
      /************************************************************************
       * Returns true if the child menu to be toggled by a click event is open.
       *
       * @private
       * @returns {boolean} Child menu is open
       ***********************************************************************/
      _childMenuToToggleIsOpen() {
        return !this.childMenuToToggle.hasAttribute("hidden");
      },
      /************************************************************************
       * Opens the child menu with the given data-rvt-sidenav-list ID value.
       *
       * @param {string} childMenuId - Child menu ID
       ***********************************************************************/
      open(t) {
        if (this._setChildMenuToOpen(t), !this._childMenuExists(t)) {
          console.warn(`No such subnav child menu '${t}' in open()`);
          return;
        }
        this._eventDispatched("SidenavListOpened", this.childMenuToOpen) && this._openChildMenu();
      },
      /************************************************************************
       * Sets references to the child menu to be opened. These references are
       * used by other submethods.
       *
       * @private
       * @param {string} childMenuId - Child menu ID
       ***********************************************************************/
      _setChildMenuToOpen(t) {
        this.childMenuToOpenToggleButton = this.element.querySelector(
          `[${this.toggleAttribute} = "${t}"]`
        ), this.childMenuToOpen = this.element.querySelector(
          `[${this.childMenuAttribute} = "${t}"]`
        );
      },
      /************************************************************************
       * Expands the child menu to be opened.
       *
       * @private
       ***********************************************************************/
      _openChildMenu() {
        this.childMenuToOpenToggleButton.setAttribute("aria-expanded", "true"), this.childMenuToOpen.removeAttribute("hidden");
      },
      /************************************************************************
       * Closes the child menu with the given data-rvt-sidenav-list ID value.
       *
       * @param {string} childMenuId - Child menu ID
       ***********************************************************************/
      close(t) {
        if (this._setChildMenuToClose(t), !this._childMenuExists(t)) {
          console.warn(`No such subnav child menu '${t}' in close()`);
          return;
        }
        this._eventDispatched("SidenavListClosed", this.childMenuToClose) && this._closeChildMenu();
      },
      /************************************************************************
       * Sets references to the child menu to be closed. These references are
       * used by other submethods.
       *
       * @private
       * @param {string} childMenuId - Child menu ID
       ***********************************************************************/
      _setChildMenuToClose(t) {
        this.childMenuToCloseToggleButton = this.element.querySelector(
          `[${this.toggleAttribute} = "${t}"]`
        ), this.childMenuToClose = this.element.querySelector(
          `[${this.childMenuAttribute} = "${t}"]`
        );
      },
      /************************************************************************
       * Collapses the child menu to be closed.
       *
       * @private
       ***********************************************************************/
      _closeChildMenu() {
        this.childMenuToCloseToggleButton.setAttribute(
          "aria-expanded",
          "false"
        ), this.childMenuToClose.setAttribute("hidden", "");
      },
      /************************************************************************
       * Returns true if a child menu with the given ID exists.
       *
       * @private
       * @returns {boolean} Child menu exists
       ***********************************************************************/
      _childMenuExists(t) {
        const e = this.element.querySelector(
          `[${this.toggleAttribute} = "${t}"]`
        ), s = this.element.querySelector(
          `[${this.childMenuAttribute} = "${t}"]`
        );
        return e && s;
      },
      /************************************************************************
       * Returns true if the custom event with the given name was successfully
       * dispatched.
       *
       * @private
       * @param {string} name - Event name
       * @returns {boolean} Event successfully dispatched
       ***********************************************************************/
      _eventDispatched(t, e) {
        return i.dispatchCustomEvent(t, this.element, {
          list: e
        });
      }
    };
  }
}
class N extends i {
  /****************************************************************************
   * Gets the switch's CSS selector.
   *
   * @static
   * @returns {string} The CSS selector
   ***************************************************************************/
  static get selector() {
    return "[data-rvt-switch]";
  }
  /****************************************************************************
   * Gets an object containing the methods that should be attached to the
   * component's root DOM element. Used by wicked-elements to initialize a DOM
   * element with Web Component-like behavior.
   *
   * @static
   * @returns {Object} Object with component methods
   ***************************************************************************/
  static get methods() {
    return {
      /************************************************************************
       * Initializes the switch.
       ***********************************************************************/
      init() {
        this._initProperties(), this._setInitialState(), i.bindMethodToDOMElement(this, "switchOn", this.switchOn), i.bindMethodToDOMElement(this, "switchOff", this.switchOff);
      },
      /************************************************************************
       * Initializes switch state properties.
       *
       * @private
       ***********************************************************************/
      _initProperties() {
        this.on = !1;
      },
      /************************************************************************
       * Sets the initial state of the switch.
       *
       * @private
       ***********************************************************************/
      _setInitialState() {
        this._hideLabelsFromAssistiveTech(), this._setInitialToggleState();
      },
      /************************************************************************
       * Hides the on/off text labels from assistive technology.
       *
       * @private
       ***********************************************************************/
      _hideLabelsFromAssistiveTech() {
        this.element.querySelectorAll("span").forEach((t) => t.setAttribute("aria-hidden", !0));
      },
      /************************************************************************
       * Sets the switch's initial toggle state.
       *
       * @private
       ***********************************************************************/
      _setInitialToggleState() {
        this.element.setAttribute("aria-checked", "false"), this._shouldBeOnByDefault() && this.switchOn(_);
      },
      /************************************************************************
       * Returns true if the switch should be toggled on by default.
       *
       * @private
       ***********************************************************************/
      _shouldBeOnByDefault() {
        return this.element.hasAttribute("data-rvt-switch-on");
      },
      /************************************************************************
       * Called when the switch is added to the DOM.
       ***********************************************************************/
      connected() {
        i.dispatchComponentAddedEvent(this.element);
      },
      /************************************************************************
       * Called when the switch is removed from the DOM.
       ***********************************************************************/
      disconnected() {
        i.dispatchComponentRemovedEvent(this.element);
      },
      /************************************************************************
       * Handles click events broadcast to the switch.
       *
       * @param {Event} event - Click event
       ***********************************************************************/
      onClick(t) {
        this._isOn() ? this.switchOff() : this.switchOn();
      },
      /************************************************************************
       * Returns true if the switch is toggled on.
       ***********************************************************************/
      _isOn() {
        return this.on;
      },
      /************************************************************************
       * Toggle the switch on.
       *
       * @param {boolean} suppressEvent - Suppress switch-on event
       ***********************************************************************/
      switchOn(t = !1) {
        this._isOn() || !t && !this._eventDispatched("SwitchToggledOn") || this._setOnState();
      },
      /************************************************************************
       * Sets the switch's state properties to represent it being on.
       *
       * @private
       ***********************************************************************/
      _setOnState() {
        this.on = !0, this.element.setAttribute("aria-checked", "true");
      },
      /************************************************************************
       * Toggle the switch off.
       *
       * @param {boolean} suppressEvent - Suppress switch-off event
       ***********************************************************************/
      switchOff(t = !1) {
        this._isOn() && (!t && !this._eventDispatched("SwitchToggledOff") || this._setOffState());
      },
      /************************************************************************
       * Sets the switch's state properties to represent it being off.
       *
       * @private
       ***********************************************************************/
      _setOffState() {
        this.on = !1, this.element.setAttribute("aria-checked", "false");
      },
      /************************************************************************
       * Returns true if the custom event with the given name was successfully
       * dispatched.
       *
       * @private
       * @param {string} name - Event name
       * @returns {boolean} Event successfully dispatched
       ***********************************************************************/
      _eventDispatched(t) {
        return i.dispatchCustomEvent(t, this.element);
      }
    };
  }
}
class H extends i {
  /****************************************************************************
   * Gets the tabs component's CSS selector.
   *
   * @static
   * @returns {string} The CSS selector
   ***************************************************************************/
  static get selector() {
    return "[data-rvt-tabs]";
  }
  /****************************************************************************
   * Gets an object containing the methods that should be attached to the
   * component's root DOM element. Used by wicked-elements to initialize a DOM
   * element with Web Component-like behavior.
   *
   * @static
   * @returns {Object} Object with component methods
   ***************************************************************************/
  static get methods() {
    return {
      /************************************************************************
       * Initializes the tabs component.
       ***********************************************************************/
      init() {
        this._initSelectors(), this._initElements(), this._initProperties(), this._initAttributes(), i.bindMethodToDOMElement(this, "activateTab", this.activateTab), i.bindMethodToDOMElement(this, "addTab", this.addTab), i.bindMethodToDOMElement(this, "removeTab", this.removeTab);
      },
      /************************************************************************
       * Initializes tabs component child element selectors.
       *
       * @private
       ***********************************************************************/
      _initSelectors() {
        this.tabAttribute = "data-rvt-tab", this.panelAttribute = "data-rvt-tab-panel", this.tabSelector = `[${this.tabAttribute}]`, this.panelSelector = `[${this.panelAttribute}]`, this.tablistSelector = "[data-rvt-tablist]", this.initialTabSelector = "[data-rvt-tab-init]";
      },
      /************************************************************************
       * Initializes tabs component child elements.
       *
       * @private
       ***********************************************************************/
      _initElements() {
        this.tablist = this.element.querySelector(this.tablistSelector), this.tabs = Array.from(this.element.querySelectorAll(this.tabSelector)), this.panels = Array.from(
          this.element.querySelectorAll(this.panelSelector)
        ), this.tablist || (this.tablist = this.tabs[0].parentElement);
      },
      /************************************************************************
       * Initializes tabs state properties.
       *
       * @private
       ***********************************************************************/
      _initProperties() {
        this.activeTab = null;
      },
      /************************************************************************
       * Initializes tabs attributes.
       *
       * @private
       ***********************************************************************/
      _initAttributes() {
        this._assignComponentElementIds(), this._setTabButtonAttributes(), this._setAriaAttributes();
      },
      /************************************************************************
       * Assigns a random ID to the tabs component if an ID was not already
       * specified in the markup.
       *
       * @private
       ***********************************************************************/
      _assignComponentElementIds() {
        this._assignTabIds(), this._assignPanelIds();
      },
      /************************************************************************
       * Assigns a random ID to each tab.
       *
       * @private
       ***********************************************************************/
      _assignTabIds() {
        this.tabs.forEach((t) => {
          i.setAttributeIfNotSpecified(
            t,
            this.tabAttribute,
            i.generateUniqueId()
          ), i.setAttributeIfNotSpecified(
            t,
            "id",
            i.generateUniqueId()
          );
        });
      },
      /************************************************************************
       * Assigns a random ID to each panel.
       *
       * @private
       ***********************************************************************/
      _assignPanelIds() {
        const t = this.panels.length;
        for (let e = 0; e < t; e++) {
          const s = this.tabs[e], r = this.panels[e], a = s.getAttribute(this.tabAttribute);
          i.setAttributeIfNotSpecified(
            r,
            this.panelAttribute,
            a
          ), i.setAttributeIfNotSpecified(r, "id", a);
        }
      },
      /************************************************************************
       * Adds `type="button"` to each tab's button element.
       *
       * @private
       ***********************************************************************/
      _setTabButtonAttributes() {
        this.tabs.forEach((t) => {
          i.setAttributeIfNotSpecified(t, "type", "button");
        });
      },
      /************************************************************************
       * Sets the tabs component's ARIA attributes.
       *
       * @private
       ***********************************************************************/
      _setAriaAttributes() {
        this.tablist.setAttribute("role", "tablist"), this.tabs.forEach((t) => t.setAttribute("role", "tab")), this.panels.forEach((t) => {
          t.setAttribute("role", "tabpanel"), t.setAttribute("tabindex", 0);
        });
        for (let t = 0; t < this.tabs.length; t++) {
          const e = this.tabs[t], s = this.panels[t], r = e.getAttribute("id");
          s.setAttribute("aria-labelledby", r);
        }
      },
      /************************************************************************
       * Called when the tabs component is added to the DOM.
       ***********************************************************************/
      connected() {
        i.dispatchComponentAddedEvent(this.element), i.watchForDOMChanges(this), this._activateInitialTab();
      },
      /************************************************************************
       * Activates the tabs component's initial tab. Defaults to the first tab
       * in the component unless the data-rvt-tab-init attribute is used.
       *
       * @private
       ***********************************************************************/
      _activateInitialTab() {
        const t = this.element.querySelector(this.initialTabSelector), e = this.panels[0];
        t ? this.activateTab(
          t.getAttribute(this.panelAttribute),
          _
        ) : this.activateTab(
          e.getAttribute(this.panelAttribute),
          _
        );
      },
      /************************************************************************
       * Called when the tabs component is removed from the DOM.
       ***********************************************************************/
      disconnected() {
        i.dispatchComponentRemovedEvent(this.element), i.stopWatchingForDOMChanges(this);
      },
      /************************************************************************
       * Handles click events broadcast to the tabs component.
       *
       * @param {Event} event - Click event
       ***********************************************************************/
      onClick(t) {
        this._eventOriginatedInsideTab(t) && this.activateTab(this._getClickedTabId(t));
      },
      /************************************************************************
       * Returns true if the given event originated inside a tab.
       *
       * @private
       * @param {Event} event - Event
       * @returns {boolean} Event originated inside a tab
       ***********************************************************************/
      _eventOriginatedInsideTab(t) {
        return t.target.closest(this.tabSelector);
      },
      /************************************************************************
       * Returns the ID of the clicked tab.
       *
       * @private
       * @param {Event} event - Click event
       * @returns {string} Clicked tab ID
       ***********************************************************************/
      _getClickedTabId(t) {
        return t.target.closest(this.tabSelector).getAttribute(this.tabAttribute);
      },
      /************************************************************************
       * Handles keydown events broadcast to the tabs component.
       *
       * @param {Event} event - Keydown event
       ***********************************************************************/
      onKeydown(t) {
        if (this._eventOriginatedInsideTab(t))
          switch (this._setNeighboringTabIndexes(t), t.keyCode) {
            case u.left:
              t.preventDefault(), this._focusPreviousTab();
              break;
            case u.right:
              t.preventDefault(), this._focusNextTab();
              break;
            case u.home:
              t.preventDefault(), this._focusFirstTab();
              break;
            case u.end:
              t.preventDefault(), this._focusLastTab();
              break;
          }
      },
      /************************************************************************
       * Sets the indexes of the tab before and after the one from which the
       * given keydown event originated. Used to determine which tabs should
       * receive focus when the left and right arrow keys are pressed.
       *
       * @private
       * @param {Event} event - Keydown event
       ***********************************************************************/
      _setNeighboringTabIndexes(t) {
        const e = t.target.closest(this.tabSelector);
        this.previousTabIndex = this.tabs.indexOf(e) - 1, this.nextTabIndex = this.tabs.indexOf(e) + 1;
      },
      /************************************************************************
       * Moves focus to the tab before the one that currently has focus. If
       * focus is currently on the first tab, move focus to the last tab.
       *
       * @private
       ***********************************************************************/
      _focusPreviousTab() {
        this.tabs[this.previousTabIndex] ? this.tabs[this.previousTabIndex].focus() : this.tabs[this.tabs.length - 1].focus();
      },
      /************************************************************************
       * Moves focus to the tab after the one that currently has focus. If
       * focus is currently on the last tab, move focus to the first tab.
       *
       * @private
       ***********************************************************************/
      _focusNextTab() {
        this.tabs[this.nextTabIndex] ? this.tabs[this.nextTabIndex].focus() : this.tabs[0].focus();
      },
      /************************************************************************
       * Moves focus to the first tab.
       *
       * @private
       ***********************************************************************/
      _focusFirstTab() {
        this.tabs[0].focus();
      },
      /************************************************************************
       * Moves focus to the last tab.
       *
       * @private
       ***********************************************************************/
      _focusLastTab() {
        this.tabs[this.tabs.length - 1].focus();
      },
      /************************************************************************
       * Activates the tab with the given ID or index.
       *
       * @param {string|number} idOrIndex - ID or index of tab to activate
       * @param {boolean} suppressEvent - Suppress tab activated event
       ***********************************************************************/
      activateTab(t, e = !1) {
        const s = this._tabIndexWasPassed(t) ? this._getTabIdFromIndex(t) : t;
        if (this._setTabToActivate(s), !this._tabToActivateExists()) {
          console.warn(`No such tab '${s}' in activateTab()`);
          return;
        }
        !e && !this._tabActivatedEventDispatched() || (this._deactivateUnselectedTabs(), this._activateSelectedTab());
      },
      /************************************************************************
       * Activates the tab with the given ID or index.
       *
       * @param {string|number} idOrIndex - ID or index of tab to activate
       ***********************************************************************/
      _tabIndexWasPassed(t) {
        return typeof t == "number";
      },
      /************************************************************************
       * Gets the ID of the tab at the given index.
       *
       * @private
       * @param {number} index - Tab index
       ***********************************************************************/
      _getTabIdFromIndex(t) {
        return this.tabs[t] ? this.tabs[t].getAttribute(this.tabAttribute) : null;
      },
      /************************************************************************
       * Updates the component's state to store references to the tab to
       * activate. Used by tab activation submethods to validate a tab
       * activation request and determine which panels should be shown or
       * hidden.
       *
       * @private
       * @param {string} tabId - ID of tab to activate
       ***********************************************************************/
      _setTabToActivate(t) {
        this.tabToActivate = this.element.querySelector(
          `[${this.tabAttribute} = "${t}"]`
        ), this.panelToActivate = this.element.querySelector(
          `[${this.panelAttribute} = "${t}"]`
        );
      },
      /************************************************************************
       * Returns true if the tab to activate actually exists in the DOM.
       *
       * @private
       * @returns {boolean} Tab to activate exists
       ***********************************************************************/
      _tabToActivateExists() {
        return this.tabToActivate && this.panelToActivate;
      },
      /************************************************************************
       * Returns true if the custom "tab activated" event was successfully
       * dispatched.
       *
       * @private
       * @returns {boolean} Event successfully dispatched
       ***********************************************************************/
      _tabActivatedEventDispatched() {
        return i.dispatchCustomEvent(
          "TabActivated",
          this.element,
          { tab: this.panelToActivate }
        );
      },
      /************************************************************************
       * Deactivates all tabs that aren't the selected tab to activate.
       *
       * @private
       ***********************************************************************/
      _deactivateUnselectedTabs() {
        this.panels.forEach((t, e) => {
          this._panelShouldBeActivated(t) || this._deactivateTab(t, e);
        });
      },
      /************************************************************************
       * Returns true if the given panel should be activated.
       *
       * @private
       * @param {HTMLElement} panel - Panel element
       * @returns {boolean} Panel should be activated
       ***********************************************************************/
      _panelShouldBeActivated(t) {
        return t.getAttribute(this.panelAttribute) === this.panelToActivate.dataset.rvtTabPanel;
      },
      /************************************************************************
       * Deactivates the given tab.
       *
       * @private
       * @param {HTMLElement} panel - Panel element to hide
       * @param {string} tabIndex - Index of tab to deactivate
       ***********************************************************************/
      _deactivateTab(t, e) {
        t.setAttribute("hidden", ""), this.tabs[e].setAttribute("aria-selected", "false"), this.tabs[e].setAttribute("tabindex", "-1");
      },
      /************************************************************************
       * Activates the currently selected tab.
       *
       * @private
       ***********************************************************************/
      _activateSelectedTab() {
        this.tabToActivate.setAttribute("aria-selected", "true"), this.tabToActivate.removeAttribute("tabindex"), this.panelToActivate.removeAttribute("hidden"), this.activeTab = this.tabToActivate;
      },
      /************************************************************************
       * Adds a tab with the given label to the component, along with its
       * associated panel. Returns an object with references to both the added
       * tab and panel:
       *
       * `{ tab: HTMLElement, panel: HTMLElement }`
       *
       * @param {string} label - Tab label
       * @param {boolean} suppressEvent - Suppress add tab event
       * @returns {object} Added tab and panel
       ***********************************************************************/
      addTab(t, e = !1) {
        const s = this._createNewTabElement(t), r = this._createNewPanelElement(s);
        if (!(!e && !this._tabAddedEventDispatched(s, r)))
          return this.tablist.appendChild(s), this.element.appendChild(r), { tab: s, panel: r };
      },
      /************************************************************************
       * Creates a new tab element to be added to the component.
       *
       * @private
       * @param {string} label - Tab label
       * @returns {HTMLElement} Tab to add
       ***********************************************************************/
      _createNewTabElement(t) {
        const e = document.createElement("button");
        return e.textContent = t, e.classList.add("rvt-tabs__tab"), e.setAttribute(this.tabAttribute, i.generateUniqueId()), e.setAttribute("id", i.generateUniqueId()), e.setAttribute("role", "tab"), e.setAttribute("aria-selected", !1), e.setAttribute("tabindex", -1), e;
      },
      /************************************************************************
       * Creates a new tab panel element to be added to the component.
       *
       * @private
       * @param {HTMLElement} tab - Tab associated with panel to create
       * @returns {HTMLElement} Panel to add
       ***********************************************************************/
      _createNewPanelElement(t) {
        const e = document.createElement("div");
        return e.classList.add("rvt-tabs__panel"), e.setAttribute(
          this.panelAttribute,
          t.getAttribute(this.tabAttribute)
        ), e.setAttribute("id", t.getAttribute(this.tabAttribute)), e.setAttribute("role", "tabpanel"), e.setAttribute("tabindex", 0), e.setAttribute("aria-labelledby", t.getAttribute("id")), e.setAttribute("hidden", !0), e;
      },
      /************************************************************************
       * Returns true if the custom "tab added" event was successfully
       * dispatched.
       *
       * @private
       * @param {HTMLElement} tab - Added tab
       * @param {HTMLElement} panel - Panel associated with added tab
       * @returns {boolean} Event successfully dispatched
       ***********************************************************************/
      _tabAddedEventDispatched(t, e) {
        return i.dispatchCustomEvent(
          "TabAdded",
          this.element,
          { tab: t, panel: e }
        );
      },
      /************************************************************************
       * Removes a tab with the given ID or index value.
       *
       * @param {string|number} idOrIndex - ID or index of tab to remove
       ***********************************************************************/
      removeTab(t) {
        const e = this._tabIndexWasPassed(t) ? this._getTabIdFromIndex(t) : t;
        if (this._setTabToRemove(e), !this._tabToRemoveExists()) {
          console.warn(`No such tab '${e}' in removeTab()`);
          return;
        }
        this._tabRemovedEventDispatched() && (this._removedTabWasActiveTab() && this._activateTabNearestToRemovedTab(), this._removeTab());
      },
      /************************************************************************
       * Updates the component's state to store references to the tab to
       * remove. Used by tab removal submethods to validate a tab removal
       * request and determine which panels should be removed from the DOM.
       *
       * @private
       * @param {string} tabId - ID of tab to remove
       ***********************************************************************/
      _setTabToRemove(t) {
        this.tabToRemove = this.element.querySelector(
          `[${this.tabAttribute}="${t}"]`
        ), this.panelToRemove = this.element.querySelector(
          `[${this.panelAttribute} = "${t}"]`
        );
      },
      /************************************************************************
       * Returns true if the tab to activate actually exists in the DOM.
       *
       * @private
       * @returns {boolean} Tab to remove exists
       ***********************************************************************/
      _tabToRemoveExists() {
        return this.tabToRemove && this.panelToRemove;
      },
      /************************************************************************
       * Returns true if the custom "tab removed" event was successfully
       * dispatched.
       *
       * @private
       * @returns {boolean} Event successfully dispatched
       ***********************************************************************/
      _tabRemovedEventDispatched() {
        return i.dispatchCustomEvent(
          "TabRemoved",
          this.element,
          {
            tab: this.tabToRemove,
            panel: this.panelToRemove
          }
        );
      },
      /************************************************************************
       * Returns true if the removed tab was the active tab.
       *
       * @private
       * @returns {boolean} Removed tab was active tab
       ***********************************************************************/
      _removedTabWasActiveTab() {
        return this.tabToRemove === this.activeTab;
      },
      /************************************************************************
       * Activates the tab nearest to the removed tab.
       *
       * @private
       ***********************************************************************/
      _activateTabNearestToRemovedTab() {
        const t = this.tabToRemove.previousElementSibling, e = this.tabToRemove.nextElementSibling;
        t ? this.activateTab(t.dataset.rvtTab) : e && this.activateTab(e.dataset.rvtTab);
      },
      /************************************************************************
       * Deletes from the DOM the tab and panel marked for removal.
       *
       * @private
       ***********************************************************************/
      _removeTab() {
        this.tabToRemove.remove(), this.panelToRemove.remove();
      }
    };
  }
}
function at() {
  x.initAll(), B.initAll(), $.initAll(), F.initAll(), q.initAll(), P.initAll(), rt.initAll(), L.initAll(), N.initAll(), H.initAll();
}
const lt = {
  Accordion: x,
  Alert: B,
  Dialog: P,
  Disclosure: $,
  Dropdown: F,
  FileInput: q,
  Sidenav: L,
  Switch: N,
  Tabs: H,
  init: at
};
export {
  x as Accordion,
  B as Alert,
  P as Dialog,
  $ as Disclosure,
  F as Dropdown,
  q as FileInput,
  L as Sidenav,
  N as Switch,
  H as Tabs,
  lt as default,
  at as init
};
//# sourceMappingURL=rivet.js.map
