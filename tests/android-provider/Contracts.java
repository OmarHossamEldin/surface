package dev.surfacephp.plugins.nfc;

import android.app.Activity;
import android.content.Intent;
import android.nfc.NdefMessage;
import android.nfc.NdefRecord;
import android.os.Bundle;
import android.util.Log;
import dev.surfacephp.plugins.native_maps.NativeMaps;
import java.nio.ByteBuffer;
import java.nio.charset.StandardCharsets;
import org.json.JSONObject;

public final class Contracts extends Activity {
    private Intent sent;

    @Override public void startActivity(Intent intent) {
        sent = intent;
    }

    private static void check(boolean ok) {
        if (!ok) throw new AssertionError();
    }

    private void map(String operation, JSONObject args, String expected) {
        sent = null;
        new NativeMaps().call(this, operation, args, result -> check(result.optBoolean("ok") == (expected != null)));
        if (expected == null) {
            check(sent == null);
        } else {
            check(Intent.ACTION_VIEW.equals(sent.getAction()));
            check(expected.equals(sent.getDataString()));
        }
    }

    @Override public void onCreate(Bundle state) {
        super.onCreate(state);
        try {
            String text = "Привет 🌍";
            byte[] bytes = Nfc.encode(text, true, 256).toByteArray();
            check(text.equals(Nfc.decode(new NdefMessage(bytes), false)));
            check(((JSONObject) Nfc.decode(new NdefMessage(bytes), true)).getInt("textBytes")
                == text.getBytes(StandardCharsets.UTF_8).length);
            byte[] utf16 = text.getBytes(StandardCharsets.UTF_16);
            byte[] payload = ByteBuffer.allocate(3 + utf16.length).put((byte) 0x82)
                .put((byte) 'r').put((byte) 'u').put(utf16).array();
            NdefRecord record = new NdefRecord(NdefRecord.TNF_WELL_KNOWN, NdefRecord.RTD_TEXT, null, payload);
            check(text.equals(Nfc.decode(new NdefMessage(NdefRecord.createUri("https://example.org"), record), false)));
            check("empty".equals(((JSONObject) Nfc.decode(null, true)).getString("kind")));
            for (boolean writable : new boolean[]{true, false}) {
                try {
                    Nfc.encode(text, writable, writable ? bytes.length - 1 : bytes.length);
                    throw new AssertionError();
                } catch (IllegalArgumentException expected) {}
            }
            Log.i("SurfaceFixture", "NDEF codec passed");
            JSONObject point = new JSONObject().put("latitude", 48.85837).put("longitude", 2.29448)
                .put("label", "Tour Eiffel");
            map("show", point, "geo:48.85837,2.29448?q=48.85837%2C2.29448(Tour%20Eiffel)");
            map("directions", point, "https://www.google.com/maps/dir/?api=1&destination=48.85837%2C2.29448");
            map("search", new JSONObject().put("query", "A & B"), "geo:0,0?q=A%20%26%20B");
            map("show", point.put("latitude", 91), null);
            Log.i("SurfaceFixture", "Map intents passed");
        } catch (Exception e) {
            throw new IllegalStateException(e);
        } finally {
            finish();
        }
    }
}
