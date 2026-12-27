<link rel="icon" href="{{ asset('fifabot-mark.svg') }}" type="image/svg+xml">
<link rel="preload" href="{{ asset('fonts/fifabot/figtree.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/fifabot.css') }}?v={{ filemtime(public_path('css/fifabot.css')) }}">
<script>
    // On a slow connection people type and press the button before Livewire is ready.
    // Hold the submit, keep what they typed, and send it once the page can.
    (() => {
        const typed = new Map()
        let pressed = null
        const remember = (event) => event.target.id && typed.set(event.target.id, event.target.value)
        const hold = (event) => {
            event.preventDefault()
            pressed = event.submitter
            pressed?.setAttribute('aria-busy', 'true')
        }

        document.addEventListener('input', remember, true)
        document.addEventListener('submit', hold, true)
        document.addEventListener('livewire:initialized', () => {
            document.removeEventListener('input', remember, true)
            document.removeEventListener('submit', hold, true)
            setTimeout(() => {
                typed.forEach((value, id) => {
                    const field = document.getElementById(id)
                    if (field && field.value !== value) {
                        field.value = value
                        field.dispatchEvent(new Event('input', { bubbles: true }))
                    }
                })
                pressed?.removeAttribute('aria-busy')
                pressed?.click()
            })
        }, { once: true })
    })()

    // An expired page reloads itself (the device is still signed in) instead of showing an error box.
    document.addEventListener('livewire:init', () => {
        Livewire.hook('request', ({ fail }) => fail(({ status, preventDefault }) => {
            if (status === 419) {
                preventDefault()
                window.location.reload()
            }
        }))
    }, { once: true })
</script>
