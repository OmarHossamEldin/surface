package dev.surfacephp.app;

import android.app.Activity;
import android.graphics.Rect;
import android.util.Log;
import android.view.View;
import java.lang.reflect.Method;
import java.util.Arrays;
import java.util.List;
import java.util.function.Consumer;

/** Optional OEM Window Extensions v1 API, without bundling AndroidX or Kotlin. */
final class SurfaceFolds implements AutoCloseable {
    private static final String PREFIX = "androidx.window.extensions.";
    private final View view;
    private final Consumer<int[]> publish;
    private final Consumer<Object> listener;
    private final View.OnLayoutChangeListener layout;
    private Object component;
    private Method remove;
    private Object current;
    private boolean closed;

    SurfaceFolds(Activity activity, View view, Consumer<int[]> publish) {
        this.view = view;
        this.publish = publish;
        this.listener = info -> activity.runOnUiThread(() -> {
            if (closed) return;
            current = info;
            refresh();
        });
        this.layout = (v, l, t, r, b, oldL, oldT, oldR, oldB) -> refresh();
        publish.accept(new int[0]);
        try {
            Object extensions = Class.forName(PREFIX + "WindowExtensionsProvider")
                .getMethod("getWindowExtensions").invoke(null);
            component = Class.forName(PREFIX + "WindowExtensions")
                .getMethod("getWindowLayoutComponent").invoke(extensions);
            if (component == null) return;
            Class<?> api = Class.forName(PREFIX + "layout.WindowLayoutComponent");
            remove = api.getMethod("removeWindowLayoutInfoListener", Consumer.class);
            api.getMethod("addWindowLayoutInfoListener", Activity.class, Consumer.class)
                .invoke(component, activity, listener);
            view.addOnLayoutChangeListener(layout);
        } catch (ClassNotFoundException unavailable) {
            // The optional system library is absent on some devices.
        } catch (ReflectiveOperationException | RuntimeException | LinkageError error) {
            Log.d("SurfacePHP", "Window layout extension unavailable", error);
        }
    }

    private void refresh() {
        if (current == null || closed || view.getWidth() == 0 || view.getHeight() == 0) return;
        try {
            List<?> features = (List<?>) Class.forName(PREFIX + "layout.WindowLayoutInfo")
                .getMethod("getDisplayFeatures").invoke(current);
            Class<?> fold = Class.forName(PREFIX + "layout.FoldingFeature");
            int[] origin = new int[2];
            view.getLocationInWindow(origin);
            int[] data = new int[6 * Math.min(32, features.size())];
            int i = 0;
            for (Object feature : features) {
                if (!fold.isInstance(feature) || i == data.length) continue;
                Rect rect = new Rect((Rect) fold.getMethod("getBounds").invoke(feature));
                rect.offset(-origin[0], -origin[1]);
                // A crease can have zero width or height. Rect.intersect drops it.
                int left = Math.max(0, rect.left), top = Math.max(0, rect.top);
                int right = Math.min(view.getWidth(), rect.right);
                int bottom = Math.min(view.getHeight(), rect.bottom);
                if (right < left || bottom < top || (right == left && bottom == top)) continue;
                int type = (Integer) fold.getMethod("getType").invoke(feature);
                int state = (Integer) fold.getMethod("getState").invoke(feature);
                if ((type != 1 && type != 2) || (state != 1 && state != 2)) continue;
                data[i++] = type;
                data[i++] = state;
                data[i++] = left;
                data[i++] = top;
                data[i++] = right - left;
                data[i++] = bottom - top;
            }
            publish.accept(Arrays.copyOf(data, i));
        } catch (ReflectiveOperationException | RuntimeException | LinkageError error) {
            publish.accept(new int[0]);
            Log.w("SurfacePHP", "Cannot read folding features", error);
        }
    }

    @Override public void close() {
        closed = true;
        view.removeOnLayoutChangeListener(layout);
        publish.accept(new int[0]);
        if (remove == null) return;
        try {
            remove.invoke(component, listener);
        } catch (ReflectiveOperationException | RuntimeException | LinkageError error) {
            Log.d("SurfacePHP", "Window layout listener already detached", error);
        }
    }
}
