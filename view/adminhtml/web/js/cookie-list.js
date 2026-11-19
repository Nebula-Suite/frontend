/**
 * The cookie list table on the cookie consent form.
 *
 * The rows live here, not in form fields. As a section model in `nebulaModels` the component posts
 * the list as one JSON value in `cookie_list`, so an emptied list still reaches the save.
 *
 * Registered on `alpine:init` and immediately if Alpine is already present, because which of the
 * two applies depends on script order between packages.
 */
(function () {
    'use strict';

    var FIELDS = ['category', 'name', 'provider', 'purpose', 'duration'];
    var MODEL_KEY = 'section:nebulaCookieConsentCookieList';

    /**
     * @typedef {{key: number, category: string, name: string, provider: string, purpose: string, duration: string}} CookieRow
     */

    /**
     * @param {{rows: Array<Object<string, string>>, inherit: boolean, categories: Array<{value: string, label: string}>,
     *     maxRows: number, rowLabel: string, nameRequired: string, tooMany: string}} config
     * @returns {Object}
     */
    function component(config) {
        var nextKey = 0;

        /**
         * @param {Object<string, string>} source
         * @returns {CookieRow}
         */
        function toRow(source) {
            /** @type {CookieRow} */
            var row = { key: nextKey++ };
            FIELDS.forEach(function (field) {
                row[field] = typeof source[field] === 'string' ? source[field] : '';
            });
            if (row.category === '') {
                row.category = config.categories[0].value;
            }

            return row;
        }

        return {
            /** @type {Array<CookieRow>} */
            rows: (config.rows || []).map(toRow),
            /** @type {boolean} */
            inherit: config.inherit,
            categories: config.categories,
            maxRows: config.maxRows,
            /** @type {string} */
            error: '',
            /** @type {boolean} */
            showErrors: false,

            init: function () {
                window.Alpine.store('nebulaModels').register(MODEL_KEY, this);
            },

            destroy: function () {
                window.Alpine.store('nebulaModels').unregister(MODEL_KEY);
            },

            /**
             * @returns {void}
             */
            add: function () {
                if (this.rows.length >= this.maxRows) {
                    return;
                }
                this.rows.push(toRow({}));
                this.$nextTick(function () {
                    var inputs = this.$root.querySelectorAll('tbody tr:last-child input');
                    if (inputs.length > 0) {
                        inputs[0].focus();
                    }
                }.bind(this));
            },

            /**
             * @param {number} index
             * @returns {void}
             */
            remove: function (index) {
                this.rows.splice(index, 1);
                this.error = '';
            },

            /**
             * An accessible name for a control in a row, such as "Name, cookie 2".
             *
             * @param {string} column
             * @param {number} index
             * @returns {string}
             */
            label: function (column, index) {
                return column + ', ' + config.rowLabel.replace('%1', String(index + 1));
            },

            /**
             * @returns {boolean}
             */
            validate: function () {
                if (this.inherit) {
                    this.error = '';
                    return true;
                }
                this.showErrors = true;
                if (this.rows.length > this.maxRows) {
                    this.error = config.tooMany;
                    return false;
                }
                var missing = this.rows.some(function (row) {
                    return row.name.trim() === '';
                });
                this.error = missing ? config.nameRequired : '';

                return !missing;
            },

            /**
             * @returns {Array<{name: string, value: string}>}
             */
            serialize: function () {
                var list = this.rows.map(function (row) {
                    var out = {};
                    FIELDS.forEach(function (field) {
                        out[field] = row[field].trim();
                    });
                    return out;
                });

                return [
                    { name: 'cookie_list', value: JSON.stringify(list) },
                    { name: 'cookie_list_inherit', value: this.inherit ? '1' : '0' }
                ];
            }
        };
    }

    function register() {
        if (window.Alpine) {
            window.Alpine.data('nebulaCookieConsentCookieList', component);
        }
    }

    register();
    document.addEventListener('alpine:init', register);
})();
