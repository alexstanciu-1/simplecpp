package dev.simplecpp.smoke;

import android.app.Activity;
import android.os.Bundle;
import android.util.AtomicFile;
import android.util.Log;
import android.view.View;
import android.webkit.WebView;
import android.widget.FrameLayout;
import org.json.JSONArray;
import org.json.JSONObject;

import java.io.File;
import java.io.FileOutputStream;
import java.io.IOException;
import java.nio.charset.StandardCharsets;

public final class ScppMobileSmokeActivity extends Activity {
	private static final String LOG = "ScppMobileSmoke";

	static {
		System.loadLibrary("scpp_mobile_smoke");
	}

	private final JSONArray observations = new JSONArray();
	private FrameLayout container;
	private WebView webview;

	private static native int nativeObserve(WebView view, byte[] destination, int[] details);

	@Override
	protected void onCreate(Bundle state) {
		super.onCreate(state);
		try {
			observe("initial", 0, null);
			container = new FrameLayout(this);
			webview = new WebView(this);
			webview.addOnAttachStateChangeListener(new View.OnAttachStateChangeListener() {
				@Override
				public void onViewAttachedToWindow(View view) {
					view.removeOnAttachStateChangeListener(this);
					view.post(() -> attached((WebView) view));
				}

				@Override
				public void onViewDetachedFromWindow(View view) {}
			});
			container.addView(webview);
			setContentView(container);
		} catch (Exception error) {
			finishReport(error);
		}
	}

	private void attached(WebView view) {
		if (isFinishing() || isDestroyed()) {
			return;
		}
		try {
			observe("attached", 1, view);
			container.removeView(view);
			observe("detached", 0, view);
			view.destroy();
			webview = null;
			finishReport(null);
		} catch (Exception error) {
			finishReport(error);
		}
	}

	private void observe(String phase, int expectedReady, WebView view) throws Exception {
		if (view != null && view.isAttachedToWindow() != (expectedReady == 1)) {
			throw new IllegalStateException("Unexpected View attachment for " + phase);
		}
		byte[] payload = new byte[4096];
		int[] details = new int[3];
		int status = nativeObserve(view, payload, details);
		if (status != 0 || details[0] <= 0 || details[0] > payload.length
				|| details[1] != expectedReady || details[2] == 0) {
			throw new IllegalStateException("Embedded probe failed at " + phase + " with status " + status);
		}
		String artifact = phase + ".json";
		write(artifact, payload, details[0]);
		observations.put(new JSONObject()
				.put("phase", phase)
				.put("host_ready", details[1])
				.put("status", status)
				.put("artifact", artifact));
	}

	private void finishReport(Exception error) {
		try {
			JSONObject report = new JSONObject()
					.put("complete", error == null)
					.put("observations", observations);
			if (error != null) {
				report.put("error", error.toString());
				Log.e(LOG, "Smoke failed", error);
			}
			byte[] bytes = report.toString().getBytes(StandardCharsets.UTF_8);
			write("report.json", bytes, bytes.length);
		} catch (Exception reportError) {
			Log.e(LOG, "Cannot write smoke result", reportError);
		}
		finish();
	}

	private void write(String name, byte[] bytes, int length) throws IOException {
		AtomicFile file = new AtomicFile(new File(getFilesDir(), name));
		FileOutputStream stream = file.startWrite();
		try {
			stream.write(bytes, 0, length);
			file.finishWrite(stream);
		} catch (IOException error) {
			file.failWrite(stream);
			throw error;
		}
	}

	@Override
	protected void onDestroy() {
		if (webview != null) {
			if (webview.getParent() == container) {
				container.removeView(webview);
			}
			webview.destroy();
			webview = null;
		}
		super.onDestroy();
	}
}
