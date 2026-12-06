package live.crimewatch.app;

import android.Manifest;
import android.content.pm.PackageManager;
import android.os.Build;
import androidx.core.content.ContextCompat;
import com.getcapacitor.JSObject;
import com.getcapacitor.PermissionState;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import com.getcapacitor.annotation.Permission;
import com.getcapacitor.annotation.PermissionCallback;

@CapacitorPlugin(
    name = "CrimeWatchLocation",
    permissions = {
        @Permission(strings = {Manifest.permission.ACCESS_COARSE_LOCATION, Manifest.permission.ACCESS_FINE_LOCATION}, alias = "location"),
        @Permission(strings = {Manifest.permission.ACCESS_BACKGROUND_LOCATION}, alias = "background")
    }
)
public class CrimeWatchLocationPlugin extends Plugin {
    @PluginMethod
    public void configure(PluginCall call) {
        boolean enabled = Boolean.TRUE.equals(call.getBoolean("enabled", false));
        boolean requestPermission = Boolean.TRUE.equals(call.getBoolean("requestPermission", false));
        String id = call.getString("id");
        String secret = call.getString("secret");
        if (!enabled) {
            CrimeWatchLocationStore.clear(getContext());
            CrimeWatchLocationService.stop(getContext());
            resolveStatus(call);
            return;
        }
        CrimeWatchLocationStore.save(getContext(), true, id, secret);
        if (!CrimeWatchLocationStore.enabled(getContext())) {
            CrimeWatchLocationService.stop(getContext());
            resolveStatus(call);
            return;
        }
        if (requestPermission && "whenInUse".equals(authorization()) && getPermissionState("background") != PermissionState.GRANTED) {
            requestPermissionForAlias("background", call, "backgroundCallback");
            return;
        }
        apply();
        resolveStatus(call);
    }

    @PluginMethod
    public void status(PluginCall call) {
        resolveStatus(call);
    }

    @PermissionCallback
    private void backgroundCallback(PluginCall call) {
        apply();
        resolveStatus(call);
    }

    private void apply() {
        if (CrimeWatchLocationStore.enabled(getContext()) && "always".equals(authorization())) {
            CrimeWatchLocationService.start(getContext());
        } else {
            CrimeWatchLocationService.stop(getContext());
        }
    }

    private String authorization() {
        boolean coarse = ContextCompat.checkSelfPermission(getContext(), Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED;
        boolean fine = ContextCompat.checkSelfPermission(getContext(), Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED;
        if (!coarse && !fine) return "prompt";
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.Q) return "always";
        boolean background = ContextCompat.checkSelfPermission(getContext(), Manifest.permission.ACCESS_BACKGROUND_LOCATION) == PackageManager.PERMISSION_GRANTED;
        return background ? "always" : "whenInUse";
    }

    private void resolveStatus(PluginCall call) {
        JSObject result = new JSObject();
        result.put("authorization", authorization());
        call.resolve(result);
    }
}
