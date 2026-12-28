import React from "react";
import { documentTitle, route, timeAgo } from "@chappy/utils";
import HlsPlayer from "@/components/HlsPlayer";

/**
 * Plays a video.
 *
 * @property {boolean} canEdit True if the video belongs to the user.
 * @property {string|null} url The address of the video.
 * @property {object} video The details of the video.
 * @param {InputProps} param0
 * @returns {JSX.Element} The contents of the view.
 */
function Watch({ canEdit, url, video }) {
    const title = video.title || "Untitled video";
    documentTitle(title);
    return (
        <div className="container my-4">
            {url
                ? <div className="ratio ratio-16x9 mb-3"><HlsPlayer src={url} live={false} /></div>
                : <div className="alert alert-warning">This video can&apos;t be played right now.</div>
            }
            <div className="d-flex justify-content-between align-items-start gap-3">
                <h1 className="h4 text-break">{title}</h1>
                {canEdit && (
                    <a href={route("video.create", [video.id])} className="btn btn-sm btn-secondary">Edit</a>
                )}
            </div>
            <p className="small text-body-secondary">
                {timeAgo(video.created_at)}
                {!video.isPublic && <span className="badge text-bg-secondary ms-2">Private</span>}
            </p>
            <p className="text-break" style={{ whiteSpace: "pre-line" }}>{video.description}</p>
        </div>
    );
}
export default Watch;
