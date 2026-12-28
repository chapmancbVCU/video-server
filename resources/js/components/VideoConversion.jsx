import React, { useEffect, useState } from "react";
import { apiGet, apiPost, getCsrf, route } from "@chappy/utils";
import HlsPlayer from "@/components/HlsPlayer";

const POLL_INTERVAL = 3000;
const isActive = (conversion) => ["queued", "running"].includes(conversion?.status);

/**
 * Shows the progress of a conversion and plays the video when it is ready.
 *
 * @property {number} videoId The id of the video.
 * @property {object|null} initial The conversion when the page was loaded, or 
 * null if the video has not been converted.
 * @param {InputProps} param0
 * @returns {JSX.Element} The status of the conversion.
 */
export default function VideoConversion({ videoId, initial = null }) {
    const [conversion, setConversion] = useState(initial);
    const [error, setError] = useState(null);
    const [busy, setBusy] = useState(false);
    const [watching, setWatching] = useState(false);
    const active = isActive(conversion);

    // Check for progress until the conversion is finished.
    useEffect(() => {
        if (!active || busy) return;
        const controller = new AbortController();
        let timer = null;

        const check = async () => {
            try {
                const data = await apiGet(route("video.conversion", [videoId]), { signal: controller.signal });
                // A page instead of JSON means that the session ended.
                if (!("conversion" in data)) {
                    setError("Your session ended.  Reload the page to sign in.");
                    return;
                }
                setError(null);
                setConversion(data.conversion);
            } catch (err) {
                if (err.name === "AbortError") return;
                setError("Unable to check progress.  Trying again...");
            }
            timer = setTimeout(check, POLL_INTERVAL);
        };

        timer = setTimeout(check, POLL_INTERVAL);
        return () => {
            controller.abort();
            clearTimeout(timer);
        };
    }, [active, busy, videoId]);

    const send = async (action) => {
        setBusy(true);
        setError(null);
        try {
            const data = await apiPost(route(`video.${action}`, [videoId]), { csrf_token: getCsrf() });
            if (!("conversion" in data)) throw new Error("Your session ended.  Reload the page to sign in.");
            setConversion(data.conversion);
        } catch (err) {
            setError(err.message);
        } finally {
            setBusy(false);
        }
    };

    const convertButton = (label) => (
        <button type="button" className="btn btn-sm btn-primary" disabled={busy} onClick={() => send("convert")}>
            {label}
        </button>
    );

    return (
        <div>
            <h2 className="h5 text-center">Video</h2>
            {error && <div className="alert alert-warning" role="alert">{error}</div>}

            {!conversion && (
                <p className="text-center">This video has not been converted. {convertButton("Convert")}</p>
            )}

            {active && (
                <>
                    <p className="text-center mb-2" role="status">
                        {conversion.status === "queued" ? "Waiting to convert..." : `Converting: ${conversion.progress}%`}
                    </p>
                    <div className="progress mb-2" role="progressbar" aria-label="Conversion progress"
                        aria-valuenow={conversion.progress} aria-valuemin="0" aria-valuemax="100">
                        <div className="progress-bar" style={{ width: `${conversion.progress}%` }} />
                    </div>
                    {conversion.stalled && (
                        <div className="alert alert-warning">
                            There has been no progress for a few minutes. The queue worker may be busy or stopped.
                        </div>
                    )}
                    <div className="text-end">
                        <button type="button" className="btn btn-sm btn-outline-danger" disabled={busy}
                            onClick={() => send("cancel")}>
                            Cancel
                        </button>
                    </div>
                </>
            )}

            {conversion?.status === "failed" && (
                <p className="text-center text-danger">The video could not be converted. {convertButton("Try again")}</p>
            )}

            {conversion?.status === "cancelled" && (
                <p className="text-center">The conversion was cancelled. {convertButton("Convert")}</p>
            )}

            {conversion?.status === "complete" && !conversion.url && (
                <div className="alert alert-warning">
                    The video is converted, but it can&apos;t be played because VOD_SECRET is not set.
                </div>
            )}

            {conversion?.url && (watching
                ? <div className="ratio ratio-16x9"><HlsPlayer src={conversion.url} live={false} /></div>
                : (
                    <p className="text-center">
                        The video is ready.{" "}
                        <button type="button" className="btn btn-sm btn-success" onClick={() => setWatching(true)}>
                            Watch
                        </button>
                    </p>
                )
            )}
        </div>
    );
}
