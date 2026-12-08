package ir.xplayer.android;

import android.app.Activity;
import android.app.AlertDialog;
import android.graphics.Color;
import android.net.Uri;
import android.os.Bundle;
import android.view.View;
import android.view.WindowManager;
import android.webkit.CookieManager;
import android.webkit.WebChromeClient;
import android.webkit.WebResourceError;
import android.webkit.WebResourceRequest;
import android.webkit.WebSettings;
import android.webkit.WebView;
import android.webkit.WebViewClient;
import android.widget.FrameLayout;
import android.widget.Toast;

public final class PlayerActivity extends Activity {
    private static final String SITE = "app.xplayer.ir";
    private static final String PLAYER = "https://" + SITE + "/";
    private static final String LEGACY = "https://xplayer.ir/?page=watch";

    private FrameLayout root;
    private WebView web;
    private View videoView;
    private WebChromeClient.CustomViewCallback videoCallback;

    @Override
    public void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().addFlags(WindowManager.LayoutParams.FLAG_SECURE);

        root = new FrameLayout(this);
        root.setBackgroundColor(Color.BLACK);
        root.setOnApplyWindowInsetsListener((view, insets) -> {
            view.setPadding(insets.getSystemWindowInsetLeft(), insets.getSystemWindowInsetTop(),
                    insets.getSystemWindowInsetRight(), insets.getSystemWindowInsetBottom());
            return insets;
        });
        setContentView(root);

        web = new WebView(this);
        web.setBackgroundColor(Color.BLACK);
        WebSettings settings = web.getSettings();
        settings.setUserAgentString(settings.getUserAgentString() + " XPlayerAndroid/1");
        settings.setJavaScriptEnabled(true);
        settings.setDomStorageEnabled(true);
        settings.setAllowFileAccess(false);
        settings.setAllowContentAccess(false);
        settings.setMixedContentMode(WebSettings.MIXED_CONTENT_NEVER_ALLOW);
        CookieManager cookies = CookieManager.getInstance();
        cookies.setAcceptCookie(true);
        cookies.setAcceptThirdPartyCookies(web, false);

        web.setWebViewClient(new WebViewClient() {
            @Override
            public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                if (!request.isForMainFrame()) {
                    return false;
                }
                if (isTrusted(request.getUrl())) {
                    return false;
                }
                Toast.makeText(PlayerActivity.this,
                        "این آدرس خارج از پلیر ایکس‌پلیر است.", Toast.LENGTH_SHORT).show();
                return true;
            }

            @Override
            public void onReceivedError(WebView view, WebResourceRequest request, WebResourceError error) {
                if (request.isForMainFrame() && !isFinishing()) {
                    new AlertDialog.Builder(PlayerActivity.this)
                            .setMessage("اتصال به ایکس‌پلیر برقرار نشد.")
                            .setPositiveButton("تلاش دوباره", (dialog, button) -> web.loadUrl(PLAYER))
                            .setNegativeButton("بستن", (dialog, button) -> finish())
                            .show();
                }
            }

            @Override
            public void onPageFinished(WebView view, String url) {
                if (isTrusted(Uri.parse(url))) {
                    getPreferences(MODE_PRIVATE).edit().putBoolean("visited_app_host", true).apply();
                    cookies.flush();
                }
            }
        });
        web.setWebChromeClient(new WebChromeClient() {
            @Override
            public void onShowCustomView(View view, CustomViewCallback callback) {
                if (videoView != null) {
                    callback.onCustomViewHidden();
                    return;
                }
                videoView = view;
                videoCallback = callback;
                web.setVisibility(View.INVISIBLE);
                root.addView(view, new FrameLayout.LayoutParams(
                        FrameLayout.LayoutParams.MATCH_PARENT, FrameLayout.LayoutParams.MATCH_PARENT));
            }

            @Override
            public void onHideCustomView() {
                closeVideo();
            }
        });
        root.addView(web, new FrameLayout.LayoutParams(
                FrameLayout.LayoutParams.MATCH_PARENT, FrameLayout.LayoutParams.MATCH_PARENT));
        if (state != null && web.restoreState(state) != null && web.getUrl() != null
                && isTrusted(Uri.parse(web.getUrl()))) {
            return;
        }
        String oldCookies = cookies.getCookie(LEGACY);
        boolean hasLegacyActivation = oldCookies != null
                && java.util.regex.Pattern.compile("(?:^|;\\s*)xp_browser=").matcher(oldCookies).find();
        boolean migrate = hasLegacyActivation && !getPreferences(MODE_PRIVATE).getBoolean("visited_app_host", false);
        web.loadUrl(migrate ? LEGACY : PLAYER);
    }

    static boolean isTrusted(Uri uri) {
        return "https".equalsIgnoreCase(uri.getScheme())
                && SITE.equalsIgnoreCase(uri.getHost())
                && uri.getUserInfo() == null
                && (uri.getPort() == -1 || uri.getPort() == 443);
    }

    private void closeVideo() {
        if (videoView == null) {
            return;
        }
        root.removeView(videoView);
        videoView = null;
        web.setVisibility(View.VISIBLE);
        WebChromeClient.CustomViewCallback callback = videoCallback;
        videoCallback = null;
        callback.onCustomViewHidden();
    }

    @Override
    public void onBackPressed() {
        if (videoView != null) {
            closeVideo();
        } else if (web.canGoBack()) {
            web.goBack();
        } else {
            super.onBackPressed();
        }
    }

    @Override
    protected void onSaveInstanceState(Bundle state) {
        web.saveState(state);
        super.onSaveInstanceState(state);
    }

    @Override
    protected void onPause() {
        CookieManager.getInstance().flush();
        web.onPause();
        super.onPause();
    }

    @Override
    protected void onResume() {
        super.onResume();
        web.onResume();
    }

    @Override
    protected void onDestroy() {
        closeVideo();
        root.removeView(web);
        web.destroy();
        super.onDestroy();
    }
}
