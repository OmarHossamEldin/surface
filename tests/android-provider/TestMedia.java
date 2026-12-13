package dev.surfacephp.fixture;

import android.app.Activity;
import android.content.Intent;
import android.graphics.BitmapFactory;
import android.net.Uri;
import android.os.Bundle;
import android.util.Log;
import java.io.*;
import java.util.HashSet;

public final class TestMedia extends Activity {
    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        Intent intent = getIntent();
        try {
            if (Intent.ACTION_SEND_MULTIPLE.equals(intent.getAction())) {
                HashSet<Uri> files = new HashSet<>();
                for (int i = 0; i < intent.getClipData().getItemCount(); i++) {
                    Uri uri = intent.getClipData().getItemAt(i).getUri();
                    try (InputStream in = getContentResolver().openInputStream(uri)) {
                        android.graphics.Bitmap image = BitmapFactory.decodeStream(in);
                        if (Math.max(image.getWidth(), image.getHeight()) < 640) throw new IOException();
                        files.add(uri);
                    }
                }
                Log.i("SurfaceFixture", "JPEGs decoded: " + files.size());
            }
        } catch (IOException e) {
            throw new IllegalStateException(e);
        }
        finish();
    }
}
