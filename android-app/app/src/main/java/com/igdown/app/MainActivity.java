package com.igdown.app;

import android.app.Activity;
import android.content.Intent;
import android.graphics.Color;
import android.net.Uri;
import android.os.Bundle;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.ScrollView;
import android.widget.TextView;
import org.json.JSONArray;
import org.json.JSONObject;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public final class MainActivity extends Activity {
  private final ExecutorService executor = Executors.newSingleThreadExecutor();
  private LinearLayout results; private TextView status; private EditText input; private ProgressBar progress;
  private int pad;
  @Override public void onCreate(Bundle state) { super.onCreate(state); pad = (int)(16 * getResources().getDisplayMetrics().density); buildUi(); }
  private TextView text(String value, int size) { TextView view = new TextView(this); view.setText(value); view.setTextSize(size); view.setTextColor(Color.rgb(32,32,40)); view.setPadding(0, pad / 2, 0, pad / 2); return view; }
  private void buildUi() {
    ScrollView scroll = new ScrollView(this); LinearLayout root = new LinearLayout(this); root.setOrientation(LinearLayout.VERTICAL); root.setPadding(pad,pad,pad,pad); scroll.addView(root);
    TextView title = text("IGDown", 28); title.setTextColor(Color.rgb(91,61,245)); root.addView(title);
    root.addView(text("Public link paste karein, phir available quality select karein.", 16));
    input = new EditText(this); input.setHint("Instagram / Facebook / TikTok link"); input.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_URI); root.addView(input, new LinearLayout.LayoutParams(-1,-2));
    Button resolve = new Button(this); resolve.setText("Find download options"); root.addView(resolve);
    progress = new ProgressBar(this); progress.setVisibility(View.GONE); root.addView(progress);
    status = text("", 15); root.addView(status);
    results = new LinearLayout(this); results.setOrientation(LinearLayout.VERTICAL); root.addView(results); setContentView(scroll);
    resolve.setOnClickListener(v -> lookup());
  }
  private void lookup() {
    String link = input.getText().toString().trim(); if (link.isEmpty()) { status.setText("Please paste a public link."); return; }
    results.removeAllViews(); status.setText("Fetching options…"); progress.setVisibility(View.VISIBLE);
    executor.execute(() -> {
      try {
        URL url = new URL(BuildConfig.API_BASE_URL.replaceAll("/$", "") + "/api/v1/resolve.php");
        HttpURLConnection con = (HttpURLConnection) url.openConnection(); con.setRequestMethod("POST"); con.setConnectTimeout(10000); con.setReadTimeout(50000); con.setDoOutput(true); con.setRequestProperty("Content-Type", "application/json"); con.setRequestProperty("X-Client", "android");
        byte[] body = new JSONObject().put("url", link).toString().getBytes(StandardCharsets.UTF_8); try (OutputStream out = con.getOutputStream()) { out.write(body); }
        java.io.InputStream stream = con.getResponseCode() < 400 ? con.getInputStream() : con.getErrorStream(); java.util.Scanner scanner = new java.util.Scanner(stream, "UTF-8").useDelimiter("\\A"); String raw = scanner.hasNext() ? scanner.next() : "{}"; JSONObject json = new JSONObject(raw);
        runOnUiThread(() -> render(json));
      } catch (Exception error) { runOnUiThread(() -> { progress.setVisibility(View.GONE); status.setText("Server se connect nahi hua. API URL aur internet check karein."); }); }
    });
  }
  private void render(JSONObject json) {
    progress.setVisibility(View.GONE); results.removeAllViews(); if (!json.optBoolean("success")) { status.setText(json.optString("message", "Could not find media.")); return; }
    status.setText(json.optString("title", "Download options")); JSONArray variants = json.optJSONArray("variants"); if (variants == null) return;
    for (int i=0; i<variants.length(); i++) { JSONObject item = variants.optJSONObject(i); if (item == null) continue; String link = item.optString("download_url"); if (link.isEmpty()) continue; Button button = new Button(this); String label = item.optString("label", "Download"); String format = item.optString("format", ""); button.setText("Download " + label + (format.isEmpty() ? "" : " · " + format.toUpperCase())); button.setOnClickListener(v -> startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(link)))); results.addView(button); }
  }
  @Override protected void onDestroy() { executor.shutdownNow(); super.onDestroy(); }
}