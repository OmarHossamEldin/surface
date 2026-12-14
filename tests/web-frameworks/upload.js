// Supply deterministic bytes to the actual file input. The browser handles
// multipart encoding, submission, redirects and response navigation.
const cookies = document.cookie.split('; ').map(pair => pair.split('=')[0]);
const profile = document.createElement('p');
profile.textContent = !cookies.includes('fixture_profile') ? 'Fresh profile'
    : cookies.includes('fixture_window') ? 'Same window' : 'Restored profile';
document.body.append(profile);
document.cookie = 'fixture_profile=yes; Max-Age=3600; SameSite=Strict; Path=/';
document.cookie = 'fixture_window=yes; SameSite=Strict; Path=/';

async function checkUploads() {
    const input = document.querySelector('#document');
    const frame = document.createElement('iframe');
    frame.name = 'receipt';
    frame.hidden = true;
    document.body.append(frame);
    input.form.target = frame.name;
    for (const size of [127, 16 * 1024 * 1024]) {
        const bytes = new Uint8Array(size).fill(65);
        const digest = await crypto.subtle.digest('SHA-256', bytes);
        const expected = Array.from(new Uint8Array(digest), b => b.toString(16).padStart(2, '0')).join('');
        const transfer = new DataTransfer();
        transfer.items.add(new File([bytes], 'sample.bin'));
        input.files = transfer.files;
        const loaded = new Promise(resolve => {
            frame.onload = () => {
                if (frame.contentWindow.location.pathname === '/upload') resolve();
            };
        });
        input.form.requestSubmit();
        await loaded;
        if (frame.contentDocument.body.textContent.trim() !== expected) throw new Error(`Mismatch ${size}`);
    }
    frame.remove();
    input.form.removeAttribute('target');
    input.form.reset();
}

const test = document.createElement('button');
test.type = 'button';
test.textContent = 'Verify';
test.addEventListener('click', async () => {
    test.disabled = true;
    const result = document.createElement('p');
    result.role = 'status';
    test.after(result);
    try {
        await checkUploads();
        result.textContent = 'Uploads passed';
    } catch (error) {
        result.textContent = String(error);
    }
});
document.body.append(test);
