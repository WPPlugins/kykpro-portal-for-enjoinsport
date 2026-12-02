/**
 * JS фронтенда плагина EnJoinSport API:
 * раскрытие подробностей записи в календаре соревнований.
 */
jQuery( function( $ ) {
	'use strict';

	$( document ).on( 'click', '.ejs-toggle-details', function( event ) {
		event.preventDefault();

		var target = $( this ).attr( 'data-target' );
		if ( ! target ) {
			return;
		}

		$( '#' + target ).toggleClass( 'ejs-details-open' );
		$( this ).toggleClass( 'ejs-open' );
	} );
} );

/* The partner calendar accepts one month per request. Keep its own filters,
 * event details and monthly view when adding the all-year option. */
(function () {
    'use strict';
    const calendars = document.querySelectorAll('enj-events[data-ejs-year]');
    if (!calendars.length || !window.customElements) return;

    function enableYear(widget) {
        const monthlyLoad = widget.load;
        const renderSelect = widget.renderSelect;
        if (typeof monthlyLoad !== 'function' || typeof renderSelect !== 'function' ||
            typeof widget.requestParams !== 'function' || !widget.state?.filters || !widget.core?.api?.get) return;

        const cache = new Map();
        const allMonths = 'all';
        widget.state.filters = { ...widget.state.filters, month: allMonths };
        widget.renderSelect = function (name, label, options, ...args) {
            if (name === 'month') {
                const selected = this.state.filters.month === allMonths ? ' selected' : '';
                options = '<option value="all"' + selected + '>Весь год</option>' + options;
            }
            return renderSelect.call(this, name, label, options, ...args);
        };

        // Cache only successful reads within this page. Evict failed reads so
        // the widget's Retry button can request missing months again.
        function fetchMonth(params, month) {
            const query = new URLSearchParams();
            for (const [name, value] of Object.entries({ ...params, month })) {
                if (value !== undefined && value !== null && value !== '') query.set(name, value);
            }
            const path = (widget.getAttribute('endpoint') || '/sdk/v1/competitions/') + '?' + query;
            const cached = cache.get(path);
            if (cached && cached.until > Date.now()) return cached.promise;
            const promise = widget.core.api.get(path).then(data => {
                const rows = Array.isArray(data) ? data : data?.results ?? data?.items;
                if (!Array.isArray(rows)) throw new Error('Invalid calendar response');
                return rows;
            }).catch(error => {
                if (cache.get(path)?.promise === promise) cache.delete(path);
                throw error;
            });
            cache.set(path, { promise, until: Date.now() + 300000 });
            return promise;
        }

        widget.load = async function () {
            if (this.state.filters.month !== allMonths) return monthlyLoad.call(this);
            const id = (this.requestId || 0) + 1;
            this.requestId = id;
            const params = this.requestParams();
            const groups = [];
            let nextMonth = 1;
            let failed = false;
            const current = () => this.isConnected && this.requestId === id;
            const fetchNextMonths = async () => {
                while (!failed && current() && nextMonth <= 12) {
                    const month = nextMonth++;
                    groups[month - 1] = await fetchMonth(params, month);
                }
            };
            this.setState({ error: '', refreshing: this.state.step !== 'loading' });
            try {
                await Promise.all([fetchNextMonths(), fetchNextMonths(), fetchNextMonths()]);
                if (!current()) return;
                const seen = new Set();
                const items = groups.flat().filter(item => {
                    const key = item.competitionID ?? item.pk;
                    if (key == null) return true;
                    if (seen.has(String(key))) return false;
                    seen.add(String(key));
                    return true;
                });
                items.sort((a, b) => String(a.date || '9999').localeCompare(String(b.date || '9999')));
                this.setState({ step: 'list', items, refreshing: false });
                this.emit('events:loaded', { count: items.length, filters: { ...this.state.filters } });
            } catch {
                failed = true;
                if (current()) this.setState({ step: 'error', refreshing: false,
                    error: 'Не удалось загрузить календарь за весь год. Попробуйте ещё раз.' });
            }
        };
    }

    calendars.forEach(widget => {
        if (typeof widget.load === 'function' && widget.state?.filters) {
            enableYear(widget);
            widget.load();
        } else {
            // The SDK upgrades the existing element after loading its module.
            // Install the year view at its first load, before any month is requested.
            widget.load = function () {
                delete this.load;
                enableYear(this);
                if (typeof this.load === 'function') return this.load();
            };
        }
    });
})();
