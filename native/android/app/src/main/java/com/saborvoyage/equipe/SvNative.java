package com.saborvoyage.equipe;

import android.app.DownloadManager;
import android.content.ActivityNotFoundException;
import android.content.BroadcastReceiver;
import android.content.Context;
import android.content.Intent;
import android.content.IntentFilter;
import android.content.SharedPreferences;
import android.net.Uri;
import android.os.Build;
import android.os.Environment;
import android.webkit.CookieManager;
import android.webkit.URLUtil;
import android.webkit.WebResourceRequest;
import android.webkit.WebView;
import androidx.core.content.ContextCompat;
import com.getcapacitor.BridgeWebViewClient;
import com.getcapacitor.JSArray;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.google.firebase.FirebaseApp;
import com.google.firebase.FirebaseOptions;
import java.io.File;
import java.util.HashSet;
import java.util.List;
import java.util.Set;

/**
 * Ce que les écrans ne peuvent pas faire seuls. Tout se règle depuis les écrans, donc depuis le serveur, sans nouveau paquet :
 * l'adresse de l'administration, les clés publiques de Firebase, les téléchargements et le secours (voir README).
 */
@CapacitorPlugin(name = "SvNative")
public class SvNative extends Plugin {

    static final String PREFS = "sv_native";
    private static final long RESCUE_AFTER = 7L * 24 * 3600 * 1000;
    private static final int RESCUE_OPENS = 5;
    private static String rescued = "";
    private final Set<Long> downloads = new HashSet<>();
    private BroadcastReceiver receiver;

    static SharedPreferences prefs(Context c) {
        return c.getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }

    /* ---------- Avis avec l'application fermée ---------- */

    /** Démarre Firebase avec les identifiants publics reçus du serveur ; sans eux, il reste éteint et rien n'est envoyé à Google. */
    static boolean startFirebase(Context c) {
        try {
            if (!FirebaseApp.getApps(c).isEmpty()) return true;
            SharedPreferences p = prefs(c);
            String app = p.getString("fb_app", ""), key = p.getString("fb_key", ""), project = p.getString("fb_project", ""), sender = p.getString("fb_sender", "");
            if (app.isEmpty() || key.isEmpty() || project.isEmpty() || sender.isEmpty()) return false;
            FirebaseApp.initializeApp(
                c.getApplicationContext(),
                new FirebaseOptions.Builder().setApplicationId(app).setApiKey(key).setProjectId(project).setGcmSenderId(sender).build()
            );
            return true;
        } catch (RuntimeException e) {
            return false;
        }
    }

    /** { appId, apiKey, projectId, senderId } : gardés pour les prochains lancements. ok = PushNotifications.register() peut être appelé. */
    @PluginMethod
    public void firebase(PluginCall call) {
        SharedPreferences p = prefs(getContext());
        String app = call.getString("appId", ""), key = call.getString("apiKey", ""), project = call.getString("projectId", ""), sender = call.getString("senderId", "");
        boolean same = app.equals(p.getString("fb_app", "")) && key.equals(p.getString("fb_key", "")) && project.equals(p.getString("fb_project", ""));
        if (!same) p.edit().putString("fb_app", app).putString("fb_key", key).putString("fb_project", project).putString("fb_sender", sender).commit();
        boolean running = !FirebaseApp.getApps(getContext()).isEmpty();
        call.resolve(new JSObject().put("ok", startFirebase(getContext())).put("restart", running && !same));
    }

    /* ---------- Secours : revenir aux écrans du paquet ---------- */

    /**
     * Avant d'ouvrir les écrans reçus du serveur. On revient à ceux du paquet si on le demande (appui long sur l'icône, « Réparer »),
     * ou si les écrans en service n'ont pas réussi à joindre le serveur depuis sept jours et cinq ouvertures : leur mise à jour est
     * peut-être cassée. (Les ouvertures : un téléphone resté éteint pendant des vacances n'est pas en panne.)
     */
    static void rescue(Context c, boolean asked) {
        SharedPreferences web = c.getSharedPreferences(com.getcapacitor.plugin.WebView.WEBVIEW_PREFS_NAME, Context.MODE_PRIVATE);
        String path = web.getString(com.getcapacitor.plugin.WebView.CAP_SERVER_PATH, "");
        if (path == null || path.isEmpty()) return;
        SharedPreferences p = prefs(c);
        long now = System.currentTimeMillis(), last = p.getLong("alive", 0);
        if (last == 0 || last > now) {
            p.edit().putLong("alive", now).commit();
            last = now;
        }
        int opens = p.getInt("opens", 0) + 1;
        if (!asked && (now - last < RESCUE_AFTER || opens < RESCUE_OPENS)) {
            p.edit().putInt("opens", opens).commit();
            return;
        }
        web.edit().putString(com.getcapacitor.plugin.WebView.CAP_SERVER_PATH, "").commit();
        p.edit().putLong("alive", now).putInt("opens", 0).commit();
        if (asked) rescued = new File(path).getName();
    }

    /** Les écrans en service ont joint le serveur : ils sauront se mettre à jour. */
    @PluginMethod
    public void alive(PluginCall call) {
        prefs(getContext()).edit().putLong("alive", System.currentTimeMillis()).putInt("opens", 0).apply();
        call.resolve();
    }

    /** rescued : version écartée par « Réparer » à ce lancement, à ne pas reprendre. */
    @PluginMethod
    public void state(PluginCall call) {
        call.resolve(new JSObject().put("rescued", rescued).put("firebase", !FirebaseApp.getApps(getContext()).isEmpty()));
        rescued = "";
    }

    /* ---------- Adresses affichées dans l'application ---------- */

    /** Domaines https, en plus de ceux du paquet, dont les pages restent dans l'application (changement de domaine). */
    @PluginMethod
    public void hosts(PluginCall call) {
        Set<String> ok = new HashSet<>();
        try {
            List<String> list = call.getArray("list", new JSArray()).toList();
            for (String h : list) if (h.matches("[a-z0-9-]+(\\.[a-z0-9-]+)+")) ok.add(h);
        } catch (Exception e) {
            call.reject("list");
            return;
        }
        prefs(getContext()).edit().putStringSet("hosts", ok).apply();
        call.resolve();
    }

    private boolean ours(Uri u) {
        if (u == null || u.getHost() == null || !"https".equals(u.getScheme())) return false;
        String h = u.getHost();
        return bridge.getAppAllowNavigationMask().matches(h) || prefs(getContext()).getStringSet("hosts", new HashSet<>()).contains(h);
    }

    @Override
    public Boolean shouldOverrideLoad(Uri url) {
        return ours(url) ? Boolean.FALSE : null;
    }

    @Override
    public void load() {
        final String self = Uri.parse(bridge.getLocalUrl()).getHost();
        /* Un lien qui ouvrirait l'administration à la place de l'application est rendu aux écrans, qui le montrent dans l'onglet Admin. */
        bridge.setWebViewClient(
            new BridgeWebViewClient(bridge) {
                @Override
                public boolean shouldOverrideUrlLoading(WebView view, WebResourceRequest request) {
                    Uri u = request.getUrl();
                    if (request.isForMainFrame() && ours(u) && !u.getHost().equals(self)) {
                        notifyListeners("open", new JSObject().put("url", u.toString()), true);
                        return true;
                    }
                    return super.shouldOverrideUrlLoading(view, request);
                }
            }
        );
        /* Sans effet tant que l'administration partage le domaine de l'application ; nécessaire à son onglet si le domaine change. */
        CookieManager.getInstance().setAcceptThirdPartyCookies(bridge.getWebView(), true);
        bridge.getWebView().setDownloadListener((url, agent, disposition, mime, size) -> download(url, agent, disposition, mime));
        receiver = new BroadcastReceiver() {
            @Override
            public void onReceive(Context c, Intent i) {
                long id = i.getLongExtra(DownloadManager.EXTRA_DOWNLOAD_ID, -1);
                if (downloads.remove(id)) show(id);
            }
        };
        ContextCompat.registerReceiver(getContext(), receiver, new IntentFilter(DownloadManager.ACTION_DOWNLOAD_COMPLETE), ContextCompat.RECEIVER_EXPORTED);
    }

    @Override
    protected void handleOnDestroy() {
        if (receiver != null) getContext().unregisterReceiver(receiver);
        receiver = null;
    }

    /* ---------- Factures et autres fichiers : le WebView seul les ignore ---------- */

    private void download(String url, String agent, String disposition, String mime) {
        Uri u = Uri.parse(url);
        if (!ours(u)) return;
        String name = URLUtil.guessFileName(url, disposition, mime), cookie = CookieManager.getInstance().getCookie(url);
        DownloadManager.Request r = new DownloadManager.Request(u)
            .setTitle(name)
            .setMimeType(mime)
            .setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED);
        if (cookie != null) r.addRequestHeader("Cookie", cookie);
        r.addRequestHeader("User-Agent", agent);
        /* Dossier Téléchargements ; avant Android 10 il exigerait une autorisation : le fichier reste alors dans l'espace de l'application. */
        if (Build.VERSION.SDK_INT >= 29) r.setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, name);
        else r.setDestinationInExternalFilesDir(getContext(), Environment.DIRECTORY_DOWNLOADS, name);
        downloads.add(((DownloadManager) getContext().getSystemService(Context.DOWNLOAD_SERVICE)).enqueue(r));
        notifyListeners("download", new JSObject().put("name", name));
    }

    private void show(long id) {
        DownloadManager dm = (DownloadManager) getContext().getSystemService(Context.DOWNLOAD_SERVICE);
        Uri f = dm.getUriForDownloadedFile(id);
        if (f == null) return;
        try {
            getActivity().startActivity(
                new Intent(Intent.ACTION_VIEW).setDataAndType(f, dm.getMimeTypeForDownloadedFile(id)).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)
            );
        } catch (ActivityNotFoundException e) {
            /* aucun lecteur installé : le fichier reste dans Téléchargements */
        }
    }
}
