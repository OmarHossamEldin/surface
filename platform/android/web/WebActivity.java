package dev.surfacephp.web;

import android.app.Activity;
import android.net.Uri;
import android.os.Bundle;
import android.util.Log;
import android.webkit.*;
import android.webkit.CookieManager;
import android.widget.TextView;
import java.io.*;
import java.net.*;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.StandardCopyOption;
import java.security.SecureRandom;
import java.util.concurrent.CountDownLatch;
import java.util.concurrent.TimeUnit;
import java.util.zip.ZipEntry;
import java.util.zip.ZipInputStream;
import org.json.JSONObject;

public final class WebActivity extends Activity {
    private static final String TAG = "SurfaceWeb";
    private volatile Process php;
    private volatile boolean destroyed;
    private WebView view;
    private volatile String origin;

    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        view = new WebView(this);
        view.getSettings().setJavaScriptEnabled(true);
        view.getSettings().setDomStorageEnabled(true);
        view.getSettings().setAllowFileAccess(false);
        view.getSettings().setAllowContentAccess(false);
        view.getSettings().setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        CookieManager.getInstance().setAcceptCookie(true);
        CookieManager.getInstance().setAcceptThirdPartyCookies(view, false);
        view.setWebViewClient(new WebViewClient() {
            @Override public boolean shouldOverrideUrlLoading(WebView web, WebResourceRequest request) {
                return !allowed(request.getUrl());
            }
            @Override public WebResourceResponse shouldInterceptRequest(WebView web, WebResourceRequest request) {
                if (allowed(request.getUrl())) return null;
                return new WebResourceResponse("text/plain", "UTF-8", 403, "Forbidden", java.util.Collections.emptyMap(), new ByteArrayInputStream(new byte[0]));
            }
        });
        setContentView(view);
        new Thread(() -> {
            try {
                startBackend();
            } catch (Exception error) {
                if (!destroyed) {
                    Log.e(TAG, "Web backend failed", error);
                    runOnUiThread(() -> showError("Could not start local PHP server."));
                }
            }
        }, "SurfaceWeb-start").start();
    }

    private boolean allowed(Uri uri) {
        return origin != null && "http".equals(uri.getScheme()) && "127.0.0.1".equals(uri.getHost())
            && uri.getUserInfo() == null && origin.equals("http://" + uri.getHost() + ":" + uri.getPort());
    }
    private void showError(String message) {
        if (destroyed) return;
        TextView text = new TextView(this);
        text.setText(message);
        setContentView(text);
    }
    private static String read(InputStream stream) throws IOException {
        try (InputStream in = stream; ByteArrayOutputStream out = new ByteArrayOutputStream()) {
            byte[] buffer = new byte[8192];
            int count;
            while ((count = in.read(buffer)) != -1) out.write(buffer, 0, count);
            return new String(out.toByteArray(), StandardCharsets.UTF_8);
        }
    }
    private static File directory(File parent, String name) throws IOException {
        File file = new File(parent, name);
        if (!file.isDirectory() && !file.mkdirs()) throw new IOException("Cannot create " + file);
        return file;
    }
    private File extract(JSONObject config) throws Exception {
        File root = directory(getFilesDir(), "projects");
        File project = directory(root, config.getString("version"));
        File marker = new File(project, ".surface-extracted");
        if (marker.isFile()) return project;
        try (ZipInputStream zip = new ZipInputStream(getAssets().open("project.zip"))) {
            ZipEntry entry;
            while ((entry = zip.getNextEntry()) != null) {
                File target = new File(project, entry.getName()).getCanonicalFile();
                if (!target.getPath().startsWith(project.getCanonicalPath() + File.separator)) throw new IOException("Invalid project archive path");
                if (entry.isDirectory()) {
                    if (!target.isDirectory() && !target.mkdirs()) throw new IOException("Cannot create " + target);
                } else {
                    File parent = target.getParentFile();
                    if (!parent.isDirectory() && !parent.mkdirs()) throw new IOException("Cannot create " + parent);
                    Files.copy(zip, target.toPath(), StandardCopyOption.REPLACE_EXISTING);
                }
                zip.closeEntry();
            }
        }
        if (!marker.createNewFile()) throw new IOException("Cannot finalize extraction");
        return project;
    }
    private static String token() {
        byte[] bytes = new byte[32];
        new SecureRandom().nextBytes(bytes);
        StringBuilder hex = new StringBuilder();
        for (byte b : bytes) hex.append(String.format(java.util.Locale.ROOT, "%02x", b & 255));
        return hex.toString();
    }
    private void startBackend() throws Exception {
        JSONObject config = new JSONObject(read(getAssets().open("config.json")));
        File project = extract(config);
        File publicDir = new File(project, config.getString("public")).getCanonicalFile();
        File entry = new File(publicDir, config.getString("entry")).getCanonicalFile();
        File data = directory(getFilesDir(), "data");
        File sessions = directory(data, "sessions");
        File tmp = directory(getCacheDir(), "php-tmp");
        File router = new File(getFilesDir(), "router.php");
        for (String asset : new String[]{"router.php", "web-router.php"}) {
            try (InputStream in = getAssets().open(asset)) {
                Files.copy(in, new File(getFilesDir(), asset).toPath(), StandardCopyOption.REPLACE_EXISTING);
            }
        }
        File cli = new File(getApplicationInfo().nativeLibraryDir, "libsurface_php_cli.so");
        for (int attempt = 0; attempt < 5 && !destroyed; attempt++) {
            int port;
            try (ServerSocket socket = new ServerSocket(0, 1, InetAddress.getByName("127.0.0.1"))) { port = socket.getLocalPort(); }
            String host = "127.0.0.1:" + port;
            String secret = token();
            String address = "http://" + host;
            ProcessBuilder builder = new ProcessBuilder(cli.getPath(), "-n", "-d", "opcache.enable=0", "-d", "session.save_path=" + sessions,
                "-d", "upload_tmp_dir=" + tmp, "-d", "sys_temp_dir=" + tmp, "-S", host, "-t", publicDir.getPath(), router.getPath());
            builder.directory(project).redirectErrorStream(true);
            builder.environment().remove("PHP_CLI_SERVER_WORKERS");
            builder.environment().put("TMPDIR", tmp.getPath());
            builder.environment().put("HOME", data.getPath());
            builder.environment().put("SURFACE_DATA_DIR", data.getPath());
            builder.environment().put("SURFACE_WEB_HOST", host);
            builder.environment().put("SURFACE_WEB_TOKEN", secret);
            builder.environment().put("SURFACE_WEB_PUBLIC", publicDir.getPath());
            builder.environment().put("SURFACE_WEB_ENTRY", entry.getPath());
            Process child = builder.start();
            php = child;
            if (destroyed) { child.destroy(); return; }
            CountDownLatch listening = new CountDownLatch(1);
            new Thread(() -> {
                try (BufferedReader in = new BufferedReader(new InputStreamReader(child.getInputStream(), StandardCharsets.UTF_8))) {
                    String line;
                    while ((line = in.readLine()) != null) {
                        if (line.endsWith("Development Server (" + address + ") started")) listening.countDown();
                    }
                }
                catch (IOException ignored) {}
            }, "SurfaceWeb-drain").start();
            boolean ready = false;
            for (int i = 0; i < 50 && child.isAlive() && !destroyed; i++) {
                if (listening.await(100, TimeUnit.MILLISECONDS)) {
                    ready = child.isAlive();
                    break;
                }
            }
            if (!ready) { child.destroyForcibly(); child.waitFor(); continue; }
            origin = address;
            runOnUiThread(() -> {
                if (destroyed) return;
                CookieManager.getInstance().setCookie(address, "surface_" + secret.substring(0, 24) + "=" + secret + "; Path=/; HttpOnly; SameSite=Strict", success -> {
                    if (destroyed) return;
                    if (success) view.loadUrl(address + "/"); else showError("Could not authenticate local PHP server.");
                });
            });
            Log.i(TAG, "Local PHP backend ready");
            child.waitFor();
            if (!destroyed) runOnUiThread(() -> showError("Local PHP server stopped. Restart the app."));
            return;
        }
        if (!destroyed) throw new IOException("PHP failed to bind or respond");
    }
    @Override public void onBackPressed() {
        if (view.canGoBack()) view.goBack(); else super.onBackPressed();
    }
    @Override protected void onDestroy() {
        destroyed = true;
        if (php != null) php.destroyForcibly();
        view.destroy();
        super.onDestroy();
    }
}
