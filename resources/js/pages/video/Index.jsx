import React, { useState } from "react";
import { apiPost, asset, documentTitle, getCsrf, route, timeAgo } from "@chappy/utils";
import StorageMeter from "@/components/StorageMeter";
import Pagination, { PaginationSummary } from "@chappy/components/Pagination";

const STATUSES = {
    queued: { label: "Converting", color: "info" },
    running: { label: "Converting", color: "info" },
    complete: { label: "Ready", color: "success" },
    failed: { label: "Conversion failed", color: "danger" },
};
const NOT_CONVERTED = { label: "Not converted", color: "secondary" };

/**
 * One video in the list.
 */
function VideoCard({ deleting, onDelete, video }) {
    const title = video.title || "Untitled video";
    const status = STATUSES[video.status] ?? NOT_CONVERTED;
    const editUrl = route("video.create", [video.id]);

    return (
        <div className="card h-100 shadow-sm">
            <a href={editUrl} className="ratio ratio-16x9 bg-dark card-img-top overflow-hidden" tabIndex="-1" aria-hidden="true">
                {video.thumbnail && (
                    <img src={asset("media/" + video.thumbnail, true)} alt="" className="object-fit-contain" loading="lazy" />
                )}
            </a>
            <div className="card-body">
                <h2 className="h6 card-title text-truncate" title={title}>
                    <a href={editUrl} className="text-decoration-none">{title}</a>
                </h2>
                <p className="card-text small text-body-secondary mb-2">
                    {video.length} &middot; {timeAgo(video.created_at)}
                </p>
                {video.isLive && <span className="badge text-bg-dark me-1">Live stream</span>}
                <span className={`badge text-bg-${status.color}`}>{status.label}</span>
                {!video.isPublic && <span className="badge text-bg-secondary ms-1">Private</span>}
            </div>
            <div className="card-footer d-flex justify-content-between">
                <a href={editUrl} className="btn btn-sm btn-secondary" aria-label={`Edit ${title}`}>
                    <i className="fas fa-edit"></i> Edit
                </a>
                <button type="button" className="btn btn-sm btn-danger" disabled={deleting}
                    aria-label={`Delete ${title}`} onClick={() => onDelete(video.id, title)}>
                    <i className="fa fa-trash"></i> Delete
                </button>
            </div>
        </div>
    );
}

/**
 * Lists the videos that belong to the user.
 *
 * @property {boolean} canStream True if the user can go live.
 * @property {object} pagination Information for page links.
 * @property {object} storage The space that is used and allowed.
 * @property {Array<object>} videos The videos on this page.
 * @param {InputProps} param0
 * @returns {JSX.Element} The list of videos.
 */
function Index({ canStream = false, pagination, storage, videos }) {
    documentTitle("Video Center");
    const [deleting, setDeleting] = useState(null);
    const [error, setError] = useState(null);

    const onDelete = async (id, title) => {
        const message = `Delete "${title}"?\n\nThe original video, thumbnails, and converted files will be deleted.  This can't be undone.`;
        if (!window.confirm(message)) return;

        setDeleting(id);
        setError(null);
        try {
            const data = await apiPost(route("video.delete", [id]), { csrf_token: getCsrf() });
            if (!data.success) throw new Error("Your session ended.  Reload the page to sign in.");
            window.location.reload();
        } catch (err) {
            setError(err.message);
            setDeleting(null);
        }
    };

    return (
        <>
            <h1 className="text-center mb-4">Video Center
                <a href={route("video.upload")} className="btn btn-primary btn-sm ms-3">
                    <i className="fa fa-camera"></i> Upload Video
                </a>
                {canStream && (
                    <a href={route("stream.index")} className="btn btn-outline-danger btn-sm ms-2">
                        <i className="fa fa-video-camera"></i> Go live
                    </a>
                )}
            </h1>
            {error && <div className="alert alert-danger" role="alert">{error}</div>}
            {storage && <StorageMeter storage={storage} />}
            {videos.length === 0
                ? <p className="text-center">You don&apos;t have any videos yet.</p>
                : (
                    <>
                        <PaginationSummary pagination={pagination} noun="videos" />
                        <div className="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-4 g-4 mb-4">
                            {videos.map((video) => (
                                <div className="col" key={video.id}>
                                    <VideoCard video={video} deleting={deleting !== null} onDelete={onDelete} />
                                </div>
                            ))}
                        </div>
                        <Pagination pagination={pagination} />
                    </>
                )
            }
        </>
    );
}
export default Index;
