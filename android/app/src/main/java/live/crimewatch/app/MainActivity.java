package live.crimewatch.app;

import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.graphics.Color;
import android.os.Build;
import android.os.Bundle;
import androidx.core.splashscreen.SplashScreen;
import androidx.core.view.WindowCompat;
import androidx.core.view.WindowInsetsControllerCompat;
import com.getcapacitor.BridgeActivity;

public class MainActivity extends BridgeActivity {
    @Override
    public void onCreate(Bundle savedInstanceState) {
        SplashScreen.installSplashScreen(this);
        WindowCompat.setDecorFitsSystemWindows(getWindow(), false);
        registerPlugin(CrimeWatchLocationPlugin.class);
        super.onCreate(savedInstanceState);
        getWindow().setStatusBarColor(Color.TRANSPARENT);
        getWindow().setNavigationBarColor(Color.TRANSPARENT);
        getWindow().getDecorView().setBackgroundColor(Color.parseColor("#080e18"));
        WindowInsetsControllerCompat bars = WindowCompat.getInsetsController(getWindow(), getWindow().getDecorView());
        bars.setAppearanceLightStatusBars(false);
        bars.setAppearanceLightNavigationBars(false);
        createNotificationChannels();
    }

    private void createNotificationChannels() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return;
        NotificationManager manager = getSystemService(NotificationManager.class);
        NotificationChannel alerts = new NotificationChannel("crimewatch_alerts", "CrimeWatch alerts", NotificationManager.IMPORTANCE_HIGH);
        alerts.setDescription("Nearby incidents, daily summaries, and saved report updates");
        alerts.enableVibration(true);
        NotificationChannel location = new NotificationChannel("crimewatch_location", "Alert area updates", NotificationManager.IMPORTANCE_LOW);
        location.setDescription("Shown while CrimeWatch updates the area you chose for alerts");
        location.setShowBadge(false);
        manager.createNotificationChannel(alerts);
        manager.createNotificationChannel(location);
    }
}
