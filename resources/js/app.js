/**
 * Lightweight confetti burst used to celebrate completed actions
 * (logging a workout, food, weight, saving goals). Respects reduced motion.
 */
const CONFETTI_COLOURS = ['#10b981', '#06b6d4', '#a78bfa', '#f59e0b', '#f43f5e', '#34d399'];

function prefersReducedMotion() {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

function confetti({ particleCount = 90, originX = 0.5, originY = 0.35 } = {}) {
    if (prefersReducedMotion()) {
        return;
    }

    const canvas = document.createElement('canvas');
    canvas.setAttribute('aria-hidden', 'true');
    canvas.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:9999';
    document.body.appendChild(canvas);

    const context = canvas.getContext('2d');
    const pixelRatio = window.devicePixelRatio || 1;
    canvas.width = window.innerWidth * pixelRatio;
    canvas.height = window.innerHeight * pixelRatio;
    context.scale(pixelRatio, pixelRatio);

    const particles = Array.from({ length: particleCount }, () => {
        const angle = Math.random() * Math.PI * 2;
        const speed = 4 + Math.random() * 7;

        return {
            x: window.innerWidth * originX,
            y: window.innerHeight * originY,
            velocityX: Math.cos(angle) * speed,
            velocityY: Math.sin(angle) * speed - 4,
            size: 5 + Math.random() * 5,
            rotation: Math.random() * Math.PI,
            spin: (Math.random() - 0.5) * 0.3,
            colour: CONFETTI_COLOURS[Math.floor(Math.random() * CONFETTI_COLOURS.length)],
            life: 0,
        };
    });

    const maxLife = 110;

    const frame = () => {
        context.clearRect(0, 0, window.innerWidth, window.innerHeight);

        particles.forEach((particle) => {
            particle.life++;
            particle.velocityY += 0.22;
            particle.velocityX *= 0.985;
            particle.x += particle.velocityX;
            particle.y += particle.velocityY;
            particle.rotation += particle.spin;

            context.save();
            context.globalAlpha = Math.max(0, 1 - particle.life / maxLife);
            context.translate(particle.x, particle.y);
            context.rotate(particle.rotation);
            context.fillStyle = particle.colour;
            context.fillRect(-particle.size / 2, -particle.size / 4, particle.size, particle.size / 2);
            context.restore();
        });

        if (particles[0].life < maxLife) {
            requestAnimationFrame(frame);
        } else {
            canvas.remove();
        }
    };

    requestAnimationFrame(frame);
}

window.atlasConfetti = confetti;

window.addEventListener('celebrate', (event) => {
    const detail = Array.isArray(event.detail) ? event.detail[0] ?? {} : event.detail ?? {};

    confetti({ particleCount: detail.big ? 160 : 90 });
});

/**
 * Installable app (PWA): register the service worker, offer an "Install app"
 * menu item where the browser supports it, and show a banner while offline.
 */
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

let deferredInstallPrompt = null;

function setInstallButtonsVisible(visible) {
    document.querySelectorAll('[data-install-app]').forEach((element) => {
        element.hidden = !visible;
    });
}

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;
    setInstallButtonsVisible(true);
});

window.addEventListener('appinstalled', () => {
    deferredInstallPrompt = null;
    setInstallButtonsVisible(false);
});

document.addEventListener('livewire:navigated', () => setInstallButtonsVisible(deferredInstallPrompt !== null));

document.addEventListener('click', async (event) => {
    if (!event.target.closest('[data-install-app]') || !deferredInstallPrompt) {
        return;
    }

    deferredInstallPrompt.prompt();
    await deferredInstallPrompt.userChoice;
    deferredInstallPrompt = null;
    setInstallButtonsVisible(false);
});

function updateOfflineBanner() {
    let banner = document.getElementById('offline-banner');

    if (navigator.onLine) {
        banner?.remove();

        return;
    }

    if (!banner) {
        banner = document.createElement('div');
        banner.id = 'offline-banner';
        banner.setAttribute('role', 'status');
        banner.style.cssText = 'position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:9998;max-width:calc(100% - 32px);padding:10px 16px;border-radius:12px;background:#18181b;color:#fafafa;border:1px solid rgba(255,255,255,0.15);font-size:14px;box-shadow:0 10px 30px rgba(0,0,0,0.4)';
        banner.textContent = 'You’re offline — your last screen is still here; reconnect to save.';
        document.body.appendChild(banner);
    }
}

window.addEventListener('online', updateOfflineBanner);
window.addEventListener('offline', updateOfflineBanner);
