import React from "react";
import { asset, route, timeAgo } from "@chappy/utils";

/**
 * A video that anyone can select to watch.
 *
 * @property {object} video The video.
 * @param {InputProps} param0
 * @returns {JSX.Element} The thumbnail and title.
 */
export default function VideoTile({ video }) {
    const title = video.title || "Untitled video";
    return (
        <a href={route("video.watch", [video.id])} className="card h-100 shadow-sm text-decoration-none">
            <span className="ratio ratio-16x9 d-block bg-dark card-img-top overflow-hidden">
                {video.thumbnail && (
                    <img src={asset("media/" + video.thumbnail, true)} alt="" className="object-fit-contain" loading="lazy" />
                )}
            </span>
            <span className="card-body d-block">
                <span className="card-title h6 d-block text-truncate" title={title}>{title}</span>
                <span className="small text-body-secondary">{video.length} &middot; {timeAgo(video.created_at)}</span>
            </span>
        </a>
    );
}
