<!DOCTYPE html>
<html lang="{{ $data['language'] ?? 'en' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <title>{{ $data['title'] }}</title>
    @if (! empty($data['meta_description']))
        <meta name="description" content="{{ $data['meta_description'] }}">
    @endif
    <style>{!! $data['css'] !!}</style>
    {!! $data['head_scripts'] !!}
</head>
<body style="margin: 0; background-color: #ffffff; color: #111827;">
    <div id="app-root">
        {!! $data['chunks'][0] ?? '' !!}
    </div>

    @if (count($data['chunks']) > 1)
        <script>
            (function () {
                const slug = @json($slug);
                const apiBase = @json($apiBase ?? '');
                const mode = @json($data['loading_mode']);
                const total = {{ count($data['chunks']) }};
                const delay = {{ (int) ($data['loading_config']['delay_ms'] ?? 3000) }};
                const root = document.getElementById('app-root');
                const runtimeQuery = new URLSearchParams();
                const incomingQuery = new URLSearchParams(window.location.search);

                ['subid', 'pixel', 'city'].forEach(function (key) {
                    const value = incomingQuery.get(key);

                    if (value) {
                        runtimeQuery.set(key, value);
                    }
                });

                const chunkQuery = runtimeQuery.toString();
                let current = 1;
                let loading = false;

                function onInteract() {
                    loadNextChunk(false);
                }

                function stopInteractionListeners() {
                    window.removeEventListener('scroll', onInteract);
                    window.removeEventListener('touchstart', onInteract);
                }

                async function loadNextChunk(replaceAll) {
                    if (loading || current >= total) {
                        return false;
                    }

                    loading = true;

                    try {
                        const url = apiBase + '/api/c/' + encodeURIComponent(slug) + '/' + current + (chunkQuery ? '?' + chunkQuery : '');
                        const response = await fetch(url);

                        if (!response.ok) {
                            return false;
                        }

                        const html = await response.text();

                        if (replaceAll) {
                            root.innerHTML = html;
                        } else {
                            root.insertAdjacentHTML('beforeend', html);
                        }

                        current += 1;

                        if (mode === 'chunks_interaction' && current >= total) {
                            stopInteractionListeners();
                        }

                        return true;
                    } catch (error) {
                        return false;
                    } finally {
                        loading = false;
                    }
                }

                if (mode === 'chunks_timer') {
                    const timer = window.setInterval(function () {
                        if (current >= total) {
                            window.clearInterval(timer);
                            return;
                        }

                        loadNextChunk(false);
                    }, delay);
                } else if (mode === 'whitepage_swap') {
                    window.setTimeout(async function () {
                        if (!await loadNextChunk(true)) {
                            return;
                        }

                        while (current < total) {
                            if (!await loadNextChunk(false)) {
                                break;
                            }
                        }
                    }, delay);
                } else if (mode === 'chunks_interaction') {
                    window.addEventListener('scroll', onInteract, { passive: true });
                    window.addEventListener('touchstart', onInteract, { passive: true });
                }
            })();
        </script>
    @endif

    <script>
        (function () {
            const landingId = @json($landingId ?? null);
            const subid = @json($subid ?? '');
            const apiBase = @json($apiBase ?? '');

            document.addEventListener('submit', async function (event) {
                const form = event.target instanceof Element ? event.target.closest('form[data-lead-form]') : null;

                if (! form) {
                    return;
                }

                event.preventDefault();

                const button = form.querySelector('[type="submit"]');

                if (button) {
                    button.disabled = true;
                }

                const body = new FormData(form);

                if (landingId && ! body.has('landing_id')) {
                    body.append('landing_id', landingId);
                }

                if (subid && ! body.has('subid')) {
                    body.append('subid', subid);
                }

                try {
                    const response = await fetch(apiBase + '/api/leads', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json' },
                        body: body,
                    });
                    const data = await response.json();

                    if (! response.ok) {
                        throw new Error(data.message || 'Request failed');
                    }

                    if (data.redirect) {
                        window.location.href = data.redirect;

                        return;
                    }
                } catch (error) {
                    window.alert('Could not submit the order. Please try again.');
                }

                if (button) {
                    button.disabled = false;
                }
            });
        })();
    </script>

    {!! $data['body_scripts'] !!}
</body>
</html>
