package com.igdown.app;

import android.app.Activity;
import android.app.DownloadManager;
import android.content.Context;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.os.Bundle;
import android.os.Environment;
import android.text.InputType;
import android.view.Gravity;
import android.view.View;
import android.widget.Button;
import android.widget.EditText;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONArray;
import org.json.JSONObject;

import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import java.util.Scanner;
import java.util.concurrent.ExecutorService;
import java.util.concurrent.Executors;

public final class MainActivity extends Activity {
  private final ExecutorService executor = Executors.newSingleThreadExecutor();
  private LinearLayout results;
  private TextView status;
  private EditText input;
  private ProgressBar progress;

  @Override public void onCreate(Bundle state) { super.onCreate(state); buildUi(); }

  private int dp(int value) { return (int) (value * getResources().getDisplayMetrics().density); }
  private GradientDrawable bg(int color, int radius) {
    GradientDrawable drawable = new GradientDrawable();
    drawable.setColor(color);
    drawable.setCornerRadius(dp(radius));
    return drawable;
  }
  private TextView text(String value, int size, int color) {
    TextView view = new TextView(this);
    view.setText(value); view.setTextSize(size); view.setTextColor(color);
    view.setPadding(0, dp(5), 0, dp(5));
    return view;
  }
  private void space(LinearLayout parent, int size) { parent.addView(new View(this), new LinearLayout.LayoutParams(1, dp(size))); }

  private void buildUi() {
    ScrollView scroll = new ScrollView(this);
    scroll.setFillViewport(true);
    scroll.setBackgroundColor(Color.rgb(248, 250, 252));
    LinearLayout root = new LinearLayout(this);
    root.setOrientation(LinearLayout.VERTICAL);
    root.setPadding(dp(20), dp(20), dp(20), dp(28));
    scroll.addView(root);

    LinearLayout hero = new LinearLayout(this);
    hero.setOrientation(LinearLayout.VERTICAL);
    hero.setPadding(dp(20), dp(18), dp(20), dp(18));
    hero.setBackground(bg(Color.rgb(17, 24, 39), 20));
    root.addView(hero, new LinearLayout.LayoutParams(-1, -2));
    TextView brand = text("YTDown", 30, Color.WHITE);
    brand.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
    hero.addView(brand);
    hero.addView(text("YouTube & Instagram video downloader", 15, Color.rgb(209, 213, 219)));
    hero.addView(text("Save only content you own or have permission to download.", 12, Color.rgb(156, 163, 175)));

    space(root, 22);
    TextView heading = text("Paste your video link", 21, Color.rgb(17, 24, 39));
    heading.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
    root.addView(heading);
    root.addView(text("Public YouTube videos, Shorts, Instagram Reels and posts are supported.", 14, Color.rgb(75, 85, 99)));
    space(root, 10);

    input = new EditText(this);
    input.setHint("Paste YouTube or Instagram link");
    input.setTextSize(16);
    input.setMinLines(2);
    input.setGravity(Gravity.TOP | Gravity.START);
    input.setPadding(dp(16), dp(13), dp(16), dp(13));
    input.setBackground(bg(Color.WHITE, 14));
    input.setInputType(InputType.TYPE_CLASS_TEXT | InputType.TYPE_TEXT_VARIATION_URI);
    root.addView(input, new LinearLayout.LayoutParams(-1, -2));
    space(root, 12);

    Button resolve = new Button(this);
    resolve.setText("GET DOWNLOAD OPTIONS");
    resolve.setTextColor(Color.WHITE);
    resolve.setTextSize(14);
    resolve.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
    resolve.setBackground(bg(Color.rgb(255, 23, 68), 14));
    root.addView(resolve, new LinearLayout.LayoutParams(-1, dp(52)));
    TextView note = text("Select a quality and the file will save to Downloads.", 13, Color.rgb(107, 114, 128));
    note.setGravity(Gravity.CENTER);
    root.addView(note, new LinearLayout.LayoutParams(-1, -2));

    progress = new ProgressBar(this);
    progress.setVisibility(View.GONE);
    LinearLayout.LayoutParams progressParams = new LinearLayout.LayoutParams(-2, -2);
    progressParams.gravity = Gravity.CENTER;
    root.addView(progress, progressParams);
    status = text("", 15, Color.rgb(55, 65, 81));
    status.setGravity(Gravity.CENTER);
    root.addView(status);
    results = new LinearLayout(this);
    results.setOrientation(LinearLayout.VERTICAL);
    root.addView(results);
    setContentView(scroll);
    resolve.setOnClickListener(v -> lookup());
  }

  private void lookup() {
    String link = input.getText().toString().trim();
    if (link.isEmpty()) { status.setText("Paste a YouTube or Instagram link first."); return; }
    results.removeAllViews();
    status.setText("Finding available downloads…");
    progress.setVisibility(View.VISIBLE);
    executor.execute(() -> {
      try {
        URL url = new URL(BuildConfig.API_BASE_URL.replaceAll("/$", "") + "/api/v1/resolve.php");
        HttpURLConnection connection = (HttpURLConnection) url.openConnection();
        connection.setRequestMethod("POST");
        connection.setConnectTimeout(10000);
        connection.setReadTimeout(60000);
        connection.setDoOutput(true);
        connection.setRequestProperty("Content-Type", "application/json");
        connection.setRequestProperty("X-Client", "android");
        byte[] body = new JSONObject().put("url", link).toString().getBytes(StandardCharsets.UTF_8);
        try (OutputStream out = connection.getOutputStream()) { out.write(body); }
        java.io.InputStream stream = connection.getResponseCode() < 400 ? connection.getInputStream() : connection.getErrorStream();
        Scanner scanner = new Scanner(stream, "UTF-8").useDelimiter("\\A");
        String raw = scanner.hasNext() ? scanner.next() : "{}";
        scanner.close();
        JSONObject response = new JSONObject(raw);
        runOnUiThread(() -> render(response));
      } catch (Exception error) {
        runOnUiThread(() -> { progress.setVisibility(View.GONE); status.setText("Could not reach the server. Check your internet and API URL."); });
      }
    });
  }

  private void render(JSONObject json) {
    progress.setVisibility(View.GONE);
    results.removeAllViews();
    if (!json.optBoolean("success")) { status.setText(json.optString("message", "Could not find this video.")); return; }
    status.setText(json.optString("title", "Choose a quality"));
    JSONArray variants = json.optJSONArray("variants");
    if (variants == null || variants.length() == 0) { status.setText("No downloadable quality was returned."); return; }
    for (int i = 0; i < variants.length(); i++) {
      JSONObject item = variants.optJSONObject(i);
      if (item == null) continue;
      String link = item.optString("download_url");
      if (link.isEmpty()) continue;
      String label = item.optString("label", "Download");
      String format = item.optString("format", "mp4").toLowerCase();
      String name = "YTDown_" + System.currentTimeMillis() + "_" + i + "." + format;
      Button button = new Button(this);
      button.setAllCaps(false);
      button.setText("↓  Download " + label + " · " + format.toUpperCase());
      button.setTextColor(Color.rgb(17, 24, 39));
      button.setTextSize(16);
      button.setGravity(Gravity.CENTER_VERTICAL);
      button.setPadding(dp(14), 0, dp(14), 0);
      button.setBackground(bg(Color.WHITE, 12));
      LinearLayout.LayoutParams params = new LinearLayout.LayoutParams(-1, dp(54));
      params.topMargin = dp(8);
      results.addView(button, params);
      button.setOnClickListener(v -> startDownload(link, name));
    }
  }

  private void startDownload(String link, String fileName) {
    try {
      DownloadManager.Request request = new DownloadManager.Request(Uri.parse(link));
      request.setTitle("YTDown download");
      request.setDescription("Saving " + fileName);
      request.setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
      request.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, fileName);
      ((DownloadManager) getSystemService(Context.DOWNLOAD_SERVICE)).enqueue(request);
      Toast.makeText(this, "Download started. Check Downloads when complete.", Toast.LENGTH_LONG).show();
    } catch (Exception error) {
      Toast.makeText(this, "Could not start this download.", Toast.LENGTH_LONG).show();
    }
  }

  @Override protected void onDestroy() { executor.shutdownNow(); super.onDestroy(); }
}
