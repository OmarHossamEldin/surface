package dev.surfacephp.webprobe;

import android.app.Activity;
import android.os.Bundle;
import android.util.Log;
import android.webkit.WebView;
import java.io.File;
import java.io.InputStream;
import java.net.HttpURLConnection;
import java.net.InetAddress;
import java.net.ServerSocket;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.StandardCopyOption;

/** Isolated test fixture only; not a production activity or authenticated server. */
public final class ProbeActivity extends Activity {
    private static final String TAG = "SurfaceWebProbe";
    private volatile Process php;
    private volatile boolean destroyed;

    @Override public void onCreate(Bundle saved) {
        super.onCreate(saved);
        WebView view = new WebView(this);
        setContentView(view);
        new Thread(() -> {
            try {
                String origin = runProbe();
                runOnUiThread(() -> { if (!destroyed) view.loadUrl(origin + "/probe"); });
            } catch (Exception error) {
                Log.e(TAG, "PROBE FAIL", error);
                if (php != null) php.destroy();
            }
        }).start();
    }

    private void copy(String asset, File root) throws Exception {
        File file = new File(root, asset);
        file.getParentFile().mkdirs();
        try (InputStream input = getAssets().open(asset)) {
            Files.copy(input, file.toPath(), StandardCopyOption.REPLACE_EXISTING);
        }
    }

    private String runProbe() throws Exception {
        File root = new File(getFilesDir(), "probe");
        for (String asset : new String[]{"public/index.php", "public/static.txt", "router.php"}) copy(asset, root);
        int port;
        try (ServerSocket socket = new ServerSocket(0, 1, InetAddress.getByName("127.0.0.1"))) {
            port = socket.getLocalPort();
        }
        String origin = "http://127.0.0.1:" + port;
        File cli = new File(getApplicationInfo().nativeLibraryDir, "libsurface_php_cli.so");
        ProcessBuilder builder = new ProcessBuilder(cli.getAbsolutePath(), "-n", "-d", "opcache.enable=0", "-d", "session.save_path=" + root,
                "-S", "127.0.0.1:" + port, "-t", new File(root, "public").getAbsolutePath(),
                new File(root, "router.php").getAbsolutePath());
        builder.directory(root).redirectErrorStream(true);
        builder.environment().put("TMPDIR", getCacheDir().getAbsolutePath());
        builder.environment().remove("PHP_CLI_SERVER_WORKERS");
        php = builder.start();
        if (destroyed) { php.destroy(); throw new IllegalStateException("Activity destroyed"); }
        final Process child = php;
        new Thread(() -> {
            try (java.io.BufferedReader reader = new java.io.BufferedReader(new java.io.InputStreamReader(child.getInputStream()))) {
                String line;
                while ((line = reader.readLine()) != null) Log.i(TAG, line);
            } catch (Exception ignored) {}
        }).start();
        boolean ready = false;
        for (int i = 0; i < 50 && child.isAlive(); i++) {
            try {
                HttpURLConnection c = open(origin + "/probe");
                ready = read(c).contains("8.5.12 cli-server");
                if (ready) break;
            } catch (java.io.IOException ignored) {}
            Thread.sleep(100);
        }
        check(ready, "PHP not ready");
        HttpURLConnection submit = open(origin + "/submit");
        submit.setRequestMethod("POST");
        submit.setDoOutput(true);
        submit.setRequestProperty("Content-Type", "application/x-www-form-urlencoded");
        try (java.io.OutputStream out = submit.getOutputStream()) {
            out.write("value=hello%20android".getBytes(StandardCharsets.UTF_8));
        }
        check(submit.getResponseCode() == 201, "POST status");
        String cookies = submit.getHeaderField("Set-Cookie");
        check(cookies != null, "session cookie");
        String cookie = cookies.split(";", 2)[0];
        check(read(submit).equals("POST:value=hello%20android:hello android"), "POST body / parsed form");
        HttpURLConnection result = open(origin + "/result");
        result.setRequestProperty("Cookie", cookie);
        check(read(result).equals("session:hello android"), "session round trip");
        HttpURLConnection redirect = open(origin + "/redirect");
        check(redirect.getResponseCode() == 303, "redirect status");
        check("/result".equals(redirect.getHeaderField("Location")), "redirect header");
        redirect.disconnect();
        check(read(open(origin + "/static.txt")).equals("surface-static-ok\n"), "static file");
        Log.i(TAG, "PROBE PASS: Android packaged executable, GET, POST/body/form, cookie/session, redirect and static file");
        return origin;
    }

    private static HttpURLConnection open(String url) throws Exception {
        HttpURLConnection c = (HttpURLConnection)new URL(url).openConnection();
        c.setConnectTimeout(1000);
        c.setReadTimeout(1500);
        c.setInstanceFollowRedirects(false);
        return c;
    }
    private static String read(HttpURLConnection c) throws Exception {
        try (InputStream input = c.getInputStream()) {
            java.io.ByteArrayOutputStream bytes = new java.io.ByteArrayOutputStream();
            byte[] buffer = new byte[4096];
            int count;
            while ((count = input.read(buffer)) != -1) bytes.write(buffer, 0, count);
            return new String(bytes.toByteArray(), StandardCharsets.UTF_8);
        } finally { c.disconnect(); }
    }
    private static void check(boolean ok, String field) {
        if (!ok) throw new IllegalStateException("Failed: " + field);
    }
    @Override protected void onDestroy() {
        destroyed = true;
        if (php != null) php.destroy();
        super.onDestroy();
    }
}
