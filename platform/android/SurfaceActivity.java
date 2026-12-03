package dev.surfacephp.app;

import android.os.Bundle;
import android.content.res.Configuration;
import android.system.ErrnoException;
import android.system.Os;
import android.util.Log;
import dev.makepad.android.MakepadActivity;
import java.io.File;
import java.io.FileOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.nio.file.Files;

public final class SurfaceActivity extends MakepadActivity {
    private void removeTree(File file) throws IOException {
        if (Files.isSymbolicLink(file.toPath())) {
            Files.delete(file.toPath());
            return;
        }
        File[] children = file.listFiles();
        if (children != null) {
            for (File child : children) removeTree(child);
        }
        if (file.exists() && !file.delete())
            throw new IOException("Cannot remove " + file);
    }

    private void extract(String asset, File destination) throws IOException {
        String[] children = getAssets().list(asset);
        if (children != null && children.length > 0) {
            if (!destination.isDirectory() && !destination.mkdirs())
                throw new IOException("Cannot create " + destination);
            for (String child : children)
                extract(asset + "/" + child, new File(destination, child));
        } else {
            try (InputStream input = getAssets().open(asset);
                 FileOutputStream output = new FileOutputStream(destination)) {
                byte[] buffer = new byte[16384];
                int count;
                while ((count = input.read(buffer)) != -1)
                    output.write(buffer, 0, count);
            }
        }
    }

    @Override
    public void onCreate(Bundle state) {
        Log.d("SurfacePHP", "Activity create");
        // Complete extraction before Makepad starts its native render thread.
        try {
            File cache = new File(getCacheDir(), "surface-app");
            removeTree(cache);
            extract("surface-app", cache);
            Os.setenv("SURFACE_DATA_DIR", getFilesDir().getAbsolutePath(), true);
            Os.setenv("SURFACE_PLUGIN_DIR", getApplicationInfo().nativeLibraryDir, true);
        } catch (IOException | ErrnoException error) {
            throw new IllegalStateException("Cannot extract SurfacePHP application", error);
        }
        super.onCreate(state);
    }

    @Override
    public void onConfigurationChanged(Configuration configuration) {
        super.onConfigurationChanged(configuration);
        Log.d("SurfacePHP", "Activity configuration changed without recreation");
    }

    @Override
    protected void onDestroy() {
        Log.d("SurfacePHP", "Activity destroy");
        super.onDestroy();
    }

    // Makepad's Android JNI expects this method, even for non-XR applications.
    public void switchActivity() {}
}
