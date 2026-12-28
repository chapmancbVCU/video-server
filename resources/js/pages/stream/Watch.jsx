import React, { useState } from "react";
import { documentTitle } from "@chappy/utils";
import HlsPlayer from "@/components/HlsPlayer";

/**
 * Plays a live stream.
 *
 * @property {string|null} url The address of the stream.
 * @property {string} username The user who is streaming.
 * @param {InputProps} param0
 * @returns {JSX.Element} The contents of the view.
 */
function Watch({ url, username }) {
    documentTitle(`${username} is live`);
    const [status, setStatus] = useState("");
    return (
        <div className="container my-4">
            {url
                ? <div className="ratio ratio-16x9 mb-3"><HlsPlayer src={url} live onStatus={setStatus} /></div>
                : <div className="alert alert-warning">This stream can&apos;t be played right now.</div>
            }
            <h1 className="h4"><span className="badge text-bg-danger me-2">Live</span>{username}</h1>
            <p className="small text-body-secondary" role="status">{status}</p>
        </div>
    );
}
export default Watch;
