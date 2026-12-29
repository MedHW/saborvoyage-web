package com.saborvoyage.equipe;

import android.Manifest;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.os.Build;
import android.os.Bundle;
import androidx.activity.EdgeToEdge;
import androidx.core.content.pm.ShortcutInfoCompat;
import androidx.core.content.pm.ShortcutManagerCompat;
import androidx.core.graphics.drawable.IconCompat;
import com.getcapacitor.BridgeActivity;
import java.util.Collections;

public class MainActivity extends BridgeActivity {

    private static final String REPAIR = "com.saborvoyage.equipe.REPARER";

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        SvNative.rescue(this, savedInstanceState == null && REPAIR.equals(getIntent().getAction()));
        registerPlugin(SvNative.class);
        super.onCreate(savedInstanceState);
        EdgeToEdge.enable(this);
        repairShortcut();
        // Android 13+ : sans cette autorisation, l'avis permanent « Service en cours » (position) et les alertes ne s'affichent pas.
        if (Build.VERSION.SDK_INT >= 33 && checkSelfPermission(Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(new String[] { Manifest.permission.POST_NOTIFICATIONS }, 7001);
        }
    }

    /** « Réparer » demandé alors que l'application est déjà ouverte : on la rouvre. */
    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        if (intent != getIntent() && REPAIR.equals(intent.getAction())) {
            setIntent(new Intent(Intent.ACTION_MAIN));
            SvNative.rescue(this, true);
            recreate();
        }
    }

    /** Appui long sur l'icône de l'application. */
    private void repairShortcut() {
        try {
            ShortcutManagerCompat.setDynamicShortcuts(
                this,
                Collections.singletonList(
                    new ShortcutInfoCompat.Builder(this, "reparer")
                        .setShortLabel(getString(R.string.repair))
                        .setIcon(IconCompat.createWithResource(this, R.mipmap.ic_launcher))
                        .setIntent(new Intent(this, MainActivity.class).setAction(REPAIR))
                        .build()
                )
            );
        } catch (RuntimeException e) {
            /* lanceur sans raccourcis */
        }
    }
}
