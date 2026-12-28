import React, { useEffect, useState } from "react";
import { apiGet, apiPost, documentTitle, getCsrf, route } from "@chappy/utils";
import HlsPlayer from "@/components/HlsPlayer";

const POLL_INTERVAL = 5000;

/**
 * Settings for streaming software and a preview of the current stream.
 *
 * @property {boolean} hasKey True if the user has created a stream key.
 * @property {number} maxHours How long a stream can be.
 * @property {string|null} problem Why the user can't start a stream.
 * @property {string} server The address of the server for streaming software.
 * @property {object|null} stream The current stream, or null if the user is not 
 * live.
 * @param {InputProps} param0
 * @returns {JSX.Element} The contents of the view.
 */
function Index({ hasKey, maxHours, problem = null, server, stream: initialStream = null }) {
    documentTitle("Go Live");
    const [stream, setStream] = useState(initialStream);
    const [key, setKey] = useState(null);
    const [exists, setExists] = useState(hasKey);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);

    // Notice when the stream starts and ends.
    useEffect(() => {
        const controller = new AbortController();
        const timer = setInterval(async () => {
            try {
                const data = await apiGet(route("stream.status"), { signal: controller.signal });
                // The link is different each time, so keep the first one or the 
                // preview would start over.
                if ("stream" in data) {
                    setStream((current) => (current?.id === data.stream?.id ? current : data.stream));
                }
            } catch {
                // Try again next time.
            }
        }, POLL_INTERVAL);
        return () => {
            controller.abort();
            clearInterval(timer);
        };
    }, []);

    const createKey = async () => {
        if (exists && !window.confirm("Create a new key?  The current one will stop working.")) return;
        setBusy(true);
        setError(null);
        try {
            const data = await apiPost(route("stream.key"), { csrf_token: getCsrf() });
            if (!data.key) throw new Error("Your session ended.  Reload the page to sign in.");
            setKey(data.key);
            setExists(true);
        } catch (err) {
            setError(err.message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="row justify-content-center mb-5">
            <div className="col-lg-10 bg-light p-3">
                <div className="d-flex justify-content-end">
                    <a href={route("video.index")} className="btn btn-sm btn-outline-info">Videos</a>
                </div>
                <h1 className="text-center">Go Live</h1>
                <hr />
                {error && <div className="alert alert-danger" role="alert">{error}</div>}
                {problem && !stream && <div className="alert alert-warning">{problem}</div>}
                <div className="row g-4">
                    <div className="col-md-6">
                        <h2 className="h5">
                            <span role="status" className={`badge me-2 text-bg-${stream ? "danger" : "secondary"}`}>
                                {stream ? "Live" : "Offline"}
                            </span>
                            Preview
                        </h2>
                        <div className="ratio ratio-16x9 bg-dark rounded">
                            {stream
                                ? <HlsPlayer key={stream.id} src={stream.url} live />
                                : <p className="d-flex align-items-center justify-content-center text-white m-0">You are not streaming.</p>
                            }
                        </div>
                        <p className="small text-body-secondary mt-2">
                            The preview is about 10 seconds behind. When you stop, the recording is added to your videos.
                            Streams can be up to {maxHours} hours.
                        </p>
                    </div>
                    <div className="col-md-6">
                        <h2 className="h5">OBS settings</h2>
                        <p className="small">In OBS, open Settings, then Stream. Set Service to Custom, and then enter these values.</p>
                        <label htmlFor="stream-server" className="form-label">Server</label>
                        <input id="stream-server" className="form-control mb-3" readOnly value={server} onFocus={(e) => e.target.select()} />

                        <label htmlFor="stream-key" className="form-label">Stream key</label>
                        <input id="stream-key" className="form-control mb-2" readOnly onFocus={(e) => e.target.select()}
                            value={key ?? ""} placeholder={exists ? "Hidden. Create a new key if you lost it." : "Create a key to get started."} />
                        {key && (
                            <div className="alert alert-warning py-2">
                                Copy this key now. It won&apos;t be shown again. Anyone who has it can stream as you.
                            </div>
                        )}
                        <button type="button" className="btn btn-sm btn-primary" disabled={busy} onClick={createKey}>
                            {exists ? "Create a new key" : "Create a key"}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    );
}
export default Index;
