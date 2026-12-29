package com.saborvoyage.equipe;

import android.app.Application;

/** Prépare Firebase dès le lancement du processus : Android peut l'éveiller pour un avis alors que l'application est fermée. */
public class SvApp extends Application {

    @Override
    public void onCreate() {
        super.onCreate();
        SvNative.startFirebase(this);
    }
}
