# Live Streams
Users with the `Streamer` ACL can stream with software such as OBS.  When a stream ends, its recording is converted and added to the user's videos.

## 1. Nginx
Replace the `rtmp` block, which is usually in `/etc/nginx/rtmp.conf`:
```nginx
rtmp {
    access_log off;
    notify_method post;

    # Streaming software connects here with a private key.
    server {
        listen 1935;
        chunk_size 4096;

        application live {
            live on;
            deny play all;
            on_publish http://video-server.local/stream/publish;

            # Enforces limits during a stream.  An error response ends the stream.
            on_update http://video-server.local/stream/update;
            notify_update_timeout 30s;
        }
    }

    # Accepted streams continue here with a public name.  Only this server can connect.
    server {
        listen 127.0.0.1:1936;
        chunk_size 4096;

        application show {
            live on;
            deny play all;

            hls on;
            hls_path /srv/media/live;
            hls_nested on;
            hls_fragment 2s;
            hls_playlist_length 12s;
            hls_cleanup on;

            record all;
            record_path /srv/media/recordings;
            record_unique on;

            on_publish_done http://video-server.local/stream/done;
            on_record_done http://video-server.local/stream/recorded;
        }
    }
}
```

- Use the address of your site in place of `video-server.local`.  It must resolve to this server.
- Two applications are used because the live folder would otherwise be named after the private key.
- Do not use HTTPS for these addresses.  If your site redirects HTTP to HTTPS, exclude `/stream/publish`, `/stream/update`, `/stream/done`, and `/stream/recorded`.

Then replace the `location` for `/live/` in the configuration for your site.  Remove the old one, or anyone will be able to watch live streams:
```nginx
location ~ ^/live/(?<token>[\w-]+)/(?<expires>\d+)/(?<media>[\w-]+)/(?<file>[\w-]+\.(?:m3u8|ts))$ {
    secure_link $token,$expires;
    secure_link_md5 "$expires$media YOUR_SECRET";
    if ($secure_link = "")  { return 403; }
    if ($secure_link = "0") { return 410; }

    alias /srv/media/live/$media/$file;
    types {
        application/vnd.apple.mpegurl m3u8;
        video/mp2t ts;
    }
    add_header Cache-Control "no-cache";
}
```
Use the value of `VOD_SECRET` from your `.env` file in place of `YOUR_SECRET`, the same as for `/vod/`.

## 2. Allow a User to Stream
1. In the admin dashboard, create an ACL named `Streamer`.
2. Edit the ACLs of the user and select `Streamer`.

Removing the ACL, or replacing the user's key, also ends a stream that is in progress within 30 seconds.

## 3. Who Can Watch
| Content | Who can watch |
|---------|---------------|
| Public videos | Everyone, after they are converted |
| Private videos | The owner |
| Live streams | Users who are logged in |

Recordings of live streams are private until the owner edits the video and makes it public.

A link to a live stream works for 12 hours.  A user who logs out can use a link they already have until then.

## 4. Limits
Set these in your `.env` file:

| Setting | Default | Description |
|---------|---------|-------------|
| `USER_STORAGE_GB` | 20 | Space for each user, including original videos, converted files, and recordings |
| `MAX_STREAM_HOURS` | 4 | How long a stream can be |
| `MIN_FREE_GB` | 5 | Space to keep available on the disk |

- Limits are checked every 30 seconds during a stream.  The recording is kept when a stream is stopped.
- After a stream reaches the time limit, the user has to wait 15 minutes since OBS reconnects on its own.
- A user can go over their limit by the size of the files being converted.
- Streams end if PHP can't respond, such as when PHP-FPM is restarted.

## 5. Stream
1. Go to Videos, select Go live, and create a key.
2. In OBS, set the service to Custom, and enter the server and key.
3. Set the keyframe interval to 2 seconds.

RTMP is not encrypted, so a key can be read by others on the same network.  Create a new key if that happens.
