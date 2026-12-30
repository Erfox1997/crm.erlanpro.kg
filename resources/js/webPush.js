function isInstalledWebApp() {
    return window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;
}

function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = window.atob(base64);
    const output = new Uint8Array(raw.length);

    for (let i = 0; i < raw.length; i += 1) {
        output[i] = raw.charCodeAt(i);
    }

    return output;
}

export function canUseWebPush() {
    return typeof window !== 'undefined'
        && !window.Capacitor?.isNativePlatform?.()
        && isInstalledWebApp()
        && 'serviceWorker' in navigator
        && 'PushManager' in window
        && 'Notification' in window;
}

export async function currentWebPushState() {
    if (!canUseWebPush()) {
        return 'unsupported';
    }

    return Notification.permission;
}

async function saveSubscription(subscription) {
    const json = subscription.toJSON();
    const encodings = window.PushManager?.supportedContentEncodings || [];

    await window.axios.post(route('web-push.subscriptions.store'), {
        endpoint: json.endpoint,
        keys: json.keys,
        contentEncoding: encodings.includes('aes128gcm') ? 'aes128gcm' : (encodings[0] || 'aes128gcm'),
    });
}

export async function subscribeInstalledWebPush() {
    if (!canUseWebPush()) {
        return false;
    }

    const registration = await navigator.serviceWorker.ready;
    const { data } = await window.axios.get(route('web-push.public-key'));
    if (!data?.publicKey) {
        return false;
    }

    let subscription = await registration.pushManager.getSubscription();
    if (!subscription) {
        subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(data.publicKey),
        });
    }

    await saveSubscription(subscription);

    return true;
}

export async function enableInstalledWebPush() {
    if (!canUseWebPush()) {
        return 'unsupported';
    }

    const permission = await Notification.requestPermission();
    if (permission !== 'granted') {
        return permission;
    }

    await subscribeInstalledWebPush();

    return 'granted';
}

export async function syncInstalledWebPush() {
    if (!canUseWebPush() || Notification.permission !== 'granted') {
        return false;
    }

    return subscribeInstalledWebPush();
}
