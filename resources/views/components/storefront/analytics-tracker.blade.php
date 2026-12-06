<script>
    window.sunTrack = window.sunTrack || function sunTrack(eventName, payload = {}, eventId = null) {
        if (! eventName) {
            return;
        }

        if (eventName === 'Purchase' && eventId) {
            try {
                const key = 'sun_tracked_purchase_' + eventId;
                if (window.sessionStorage && window.sessionStorage.getItem(key)) {
                    return;
                }
                window.sessionStorage?.setItem(key, '1');
            } catch (e) {}
        }

        const currency = payload.currency || 'BDT';
        const value = Number(payload.value || 0);
        const contentIds = Array.isArray(payload.content_ids) ? payload.content_ids.map(String) : [];

        if (typeof window.fbq === 'function') {
            const metaParams = {
                currency,
                value,
                content_type: payload.content_type || 'product',
            };
            if (contentIds.length > 0) {
                metaParams.content_ids = contentIds;
            }
            if (payload.content_name) {
                metaParams.content_name = payload.content_name;
            }
            if (payload.content_category) {
                metaParams.content_category = payload.content_category;
            }
            if (payload.num_items != null) {
                metaParams.num_items = Number(payload.num_items);
            }

            if (eventId) {
                window.fbq('track', eventName, metaParams, { eventID: String(eventId) });
            } else {
                window.fbq('track', eventName, metaParams);
            }
        }

        if (typeof window.gtag === 'function') {
            const gaMap = {
                ViewContent: 'view_item',
                AddToCart: 'add_to_cart',
                InitiateCheckout: 'begin_checkout',
                Purchase: 'purchase',
            };
            const gaEvent = gaMap[eventName];
            if (gaEvent) {
                const gaParams = {
                    currency,
                    value,
                    items: Array.isArray(payload.items) ? payload.items : [],
                };
                if (eventName === 'Purchase' && payload.transaction_id) {
                    gaParams.transaction_id = String(payload.transaction_id);
                }
                window.gtag('event', gaEvent, gaParams);
            }
        }
    };

    if (! window.__sunTrackListenerInstalled) {
        window.__sunTrackListenerInstalled = true;
        window.addEventListener('sun:track', function (event) {
            const detail = Array.isArray(event.detail) ? event.detail[0] : event.detail;
            if (! detail || ! detail.event) {
                return;
            }
            window.sunTrack(detail.event, detail.payload || {}, detail.eventId || null);
        });
    }
</script>
