# Surface Go

## Surface Go

Install the Surface Go Android preview client, then start a native PHP
project on your computer:

```sh
surface go .
adb reverse tcp:8765 tcp:8765
```

Scan the pairing QR code or enter `http://127.0.0.1:8765` and the printed
pairing token on the phone.
For a trusted local Wi-Fi network, use `surface go . --host <LAN-IP>`
and enter that address instead. The phone renders native NSH snapshots
and sends UI events back to the persistent PHP worker on the computer.
Source changes reload the PHP worker and preserve compatible Signal values
without rebuilding or reinstalling the preview APK.

Surface Go includes recent projects, theme settings and 13 Android
plugins, including `surfacephp/qr-scanner`, and 10 NSH feature packages.
Install any PHP APIs you use in the project on the development computer.
PHP workers execute on the development
computer, while the phone renders the UI and performs supported native
plugin operations. Plugins with additional native code require a new
client build. Local project assets are not yet transported to the client.
Connections are token-authenticated but unencrypted; use USB or a trusted
local network.

See [Surface Go](../../apps/surface-go/README.md) for build instructions.
