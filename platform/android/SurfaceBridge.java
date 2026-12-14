package com.longbridge.nsh;

/**
 * SurfacePHP bridge to NSH Android internals.
 *
 * <p>Lives in {@code com.longbridge.nsh} so it can read {@link NshView#handle},
 * which is package-private in upstream NSH. Exposes the live native handle so
 * SurfacePHP can call {@code nsh_platform_android::run_root} /
 * {@code nsh_platform_android::set_runtime} on it.
 *
 * <p>Call only on the view's UI thread while the view is alive.
 */
public final class SurfaceBridge {
    private SurfaceBridge() {}

    /** The live native peer handle of {@code view} (NSH {@code Native.create}'s value). */
    public static long handleOf(NshView view) {
        return view.handle;
    }

    /** NSH {@code ownSystemBars} is package-private; SurfacePHP apps want edge-to-edge. */
    public static void ownSystemBars(android.app.Activity activity, NshView view) {
        DevActivity.edgeToEdge(activity);
        view.ownSystemBars();
    }

    /** Resolve NSH asset:/ URIs relative to the extracted PHP application. */
    public static void useAppAssets(NshView view, String directory) {
        view.usePackageAssets(directory);
    }

    public static void exitApp(NshView view) {
        view.exitApp();
    }
}
