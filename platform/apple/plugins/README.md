# Static Apple mobile plugins

Compile on macOS with Xcode and the appropriate iOS/tvOS SDK, using
the same target and `APPLE_DEPLOYMENT_TARGET` as the host (17.0 by default).
For example, from the repository root:

```sh
bash platform/apple/plugins/build.sh aarch64-apple-ios-sim /tmp/apple-plugins \
  clipboard=plugins/clipboard/native/apple-mobile/Plugin.m \
  secure_storage=plugins/secure-storage/native/apple-mobile/Plugin.m
```

The host packager must use installed Composer plugin IDs and package source
paths rather than compiling all repository plugins. The generated registry
references only the selected plugin symbols. Link `libsurface_apple_plugins.a`
and the Foundation, UIKit, Security, Network frameworks, plus
UniformTypeIdentifiers, LocalAuthentication, CoreHaptics and UserNotifications
on iOS (only the frameworks referenced by selected plugins are required).
These are static v1 implementations with unique `surface_plugin_<id>_*`
symbols. The host calls:

```c
int surface_apple_plugin_call(const char *id, const char *operation,
                              const char *payload, char **response);
void surface_apple_plugin_free(char *response);
```

Return status 0 means not registered, 1 means response allocated, -1 means
bridge failure. Validate the v1 response envelope as usual. Requests return
`{"request":"..."}` as their value; `poll` with that token returns
`{"done":false}` or `{"done":true,"value":...}`, or an error envelope.
Completion is thread-safe and consumed once. Uncollected requests expire
after ten minutes; at most 256 requests may be outstanding.

The host must run the UIKit main queue and invoke the PHP `NativeRequest`
tick periodically; never wait synchronously for native UI completion.
For file/share presentation the app needs a foreground key window and
root controller. Face ID requires an app-specific `NSFaceIDUsageDescription`
in Info.plist. For foreground local alert display the host may implement
`UNUserNotificationCenterDelegate` presentation options; submission
success alone does not guarantee visible delivery.

| Plugin | iOS / iPadOS | tvOS |
| --- | --- | --- |
| clipboard | Text, foreground only | unavailable |
| files | Single copied document, 1 MiB | unavailable |
| share | Native text sheet with iPad popover anchor | unavailable |
| network | Path snapshot | Path snapshot |
| secure_storage | Device-only Keychain | Device-only Keychain |
| biometrics | Face ID / Touch ID, biometric-only policy | unavailable |
| haptics | Hardware-supported Core Haptics / UIKit feedback | unavailable |
| notifications | Local notification submission | unavailable |
| camera, location, permissions, device | no implementation here | no implementation here |

Network.framework does not expose Android's Internet capability validation
or billing metering; those fields are null. `expensive` reports Apple's
separate expensive-network flag. iPad hardware may lack haptics. This
source has not been compiled or device-tested on Xcode.
