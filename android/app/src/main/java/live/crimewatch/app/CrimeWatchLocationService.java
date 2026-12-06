package live.crimewatch.app;

import android.annotation.SuppressLint;
import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.pm.ServiceInfo;
import android.location.Location;
import android.location.LocationListener;
import android.location.LocationManager;
import android.os.Build;
import android.os.HandlerThread;
import android.os.IBinder;
import android.os.PowerManager;
import androidx.annotation.Nullable;
import androidx.core.app.NotificationCompat;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.nio.charset.StandardCharsets;
import org.json.JSONArray;
import org.json.JSONObject;

public class CrimeWatchLocationService extends Service {
    static final String CHANNEL_ID = "crimewatch_location";
    private static final int NOTIFICATION_ID = 4101;
    private static final String ENDPOINT = "https://crimewatch.live/alerts-api.php";
    private LocationManager locations;
    private LocationListener listener;
    private HandlerThread thread;
    private long lastUpload;

    static void start(Context context) {
        Intent intent = new Intent(context, CrimeWatchLocationService.class);
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) context.startForegroundService(intent);
        else context.startService(intent);
    }

    static void stop(Context context) {
        context.stopService(new Intent(context, CrimeWatchLocationService.class));
    }

    @Override
    public void onCreate() {
        super.onCreate();
        createChannel();
        Notification notification = notification();
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q) {
            startForeground(NOTIFICATION_ID, notification, ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION);
        } else {
            startForeground(NOTIFICATION_ID, notification);
        }
        if (!CrimeWatchLocationStore.enabled(this)) {
            stopSelf();
            return;
        }
        locations = (LocationManager) getSystemService(LOCATION_SERVICE);
        thread = new HandlerThread("CrimeWatchLocation");
        thread.start();
        listener = this::onLocation;
        requestUpdates();
    }

    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        if (!CrimeWatchLocationStore.enabled(this)) stopSelf();
        return START_STICKY;
    }

    @Override
    public void onDestroy() {
        if (locations != null && listener != null) locations.removeUpdates(listener);
        if (thread != null) thread.quitSafely();
        super.onDestroy();
    }

    @Nullable
    @Override
    public IBinder onBind(Intent intent) {
        return null;
    }

    @SuppressLint("MissingPermission")
    private void requestUpdates() {
        long interval = 5 * 60 * 1000L;
        float distance = 500f;
        try {
            if (locations.isProviderEnabled(LocationManager.NETWORK_PROVIDER)) {
                locations.requestLocationUpdates(LocationManager.NETWORK_PROVIDER, interval, distance, listener, thread.getLooper());
            } else if (locations.isProviderEnabled(LocationManager.GPS_PROVIDER)) {
                locations.requestLocationUpdates(LocationManager.GPS_PROVIDER, interval, distance, listener, thread.getLooper());
            }
        } catch (SecurityException exception) {
            CrimeWatchLocationStore.clear(this);
            stopSelf();
        }
    }

    private void onLocation(Location point) {
        if (point == null || !CrimeWatchLocationStore.enabled(this)) return;
        if (point.getAccuracy() < 0 || point.getAccuracy() > 5000) return;
        if (Math.abs(System.currentTimeMillis() - point.getTime()) >= 300_000) return;
        long now = System.currentTimeMillis();
        if (now - lastUpload < 60_000) return;
        lastUpload = now;
        upload(point);
    }

    private void upload(Location point) {
        PowerManager power = (PowerManager) getSystemService(POWER_SERVICE);
        PowerManager.WakeLock lock = power.newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "CrimeWatch:alert-area");
        lock.acquire(15_000);
        HttpURLConnection connection = null;
        try {
            double lat = Math.round(point.getLatitude() * 1000d) / 1000d;
            double lng = Math.round(point.getLongitude() * 1000d) / 1000d;
            JSONObject body = new JSONObject();
            body.put("action", "location");
            body.put("center", new JSONArray().put(lat).put(lng));
            body.put("locationUpdatedAt", point.getTime() / 1000L);
            byte[] payload = body.toString().getBytes(StandardCharsets.UTF_8);
            connection = (HttpURLConnection) new URL(ENDPOINT).openConnection();
            connection.setInstanceFollowRedirects(false);
            connection.setConnectTimeout(4000);
            connection.setReadTimeout(8000);
            connection.setRequestMethod("POST");
            connection.setRequestProperty("Content-Type", "application/json");
            connection.setRequestProperty("X-CrimeWatch-Device", CrimeWatchLocationStore.id(this));
            connection.setRequestProperty("X-CrimeWatch-Secret", CrimeWatchLocationStore.secret(this));
            connection.setDoOutput(true);
            connection.setFixedLengthStreamingMode(payload.length);
            try (OutputStream out = connection.getOutputStream()) {
                out.write(payload);
            }
            int status = connection.getResponseCode();
            if (status == 401 || status == 409) {
                CrimeWatchLocationStore.clear(this);
                stopSelf();
            }
        } catch (Exception ignored) {
            lastUpload = 0;
        } finally {
            if (connection != null) connection.disconnect();
            if (lock.isHeld()) lock.release();
        }
    }

    private void createChannel() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return;
        NotificationChannel channel = new NotificationChannel(CHANNEL_ID, "Alert area updates", NotificationManager.IMPORTANCE_LOW);
        channel.setDescription("Shown while CrimeWatch updates the area you chose for alerts");
        channel.setShowBadge(false);
        NotificationManager manager = getSystemService(NotificationManager.class);
        manager.createNotificationChannel(channel);
    }

    private Notification notification() {
        Intent open = new Intent(this, MainActivity.class);
        PendingIntent pending = PendingIntent.getActivity(this, 0, open, PendingIntent.FLAG_IMMUTABLE | PendingIntent.FLAG_UPDATE_CURRENT);
        return new NotificationCompat.Builder(this, CHANNEL_ID)
            .setContentTitle("CrimeWatch alert area")
            .setContentText("Updating your approximate location for alerts you turned on.")
            .setSmallIcon(R.drawable.ic_stat_crimewatch)
            .setOngoing(true)
            .setSilent(true)
            .setPriority(NotificationCompat.PRIORITY_LOW)
            .setContentIntent(pending)
            .build();
    }
}
