package live.crimewatch.app;

import android.content.Context;
import android.content.SharedPreferences;

final class CrimeWatchLocationStore {
    static final String PREFS = "crimewatch.location";
    private static final String ENABLED = "enabled";
    private static final String ID = "id";
    private static final String SECRET = "secret";

    private CrimeWatchLocationStore() {}

    static SharedPreferences prefs(Context context) {
        return context.getSharedPreferences(PREFS, Context.MODE_PRIVATE);
    }

    static void save(Context context, boolean enabled, String id, String secret) {
        prefs(context).edit()
            .putBoolean(ENABLED, enabled && id != null && !id.isEmpty() && secret != null && !secret.isEmpty())
            .putString(ID, id == null ? "" : id)
            .putString(SECRET, secret == null ? "" : secret)
            .apply();
    }

    static void clear(Context context) {
        prefs(context).edit().clear().apply();
    }

    static boolean enabled(Context context) {
        return prefs(context).getBoolean(ENABLED, false);
    }

    static String id(Context context) {
        return prefs(context).getString(ID, "");
    }

    static String secret(Context context) {
        return prefs(context).getString(SECRET, "");
    }
}
