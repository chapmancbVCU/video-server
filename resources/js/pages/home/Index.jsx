import React from "react";
import { documentTitle, route } from "@chappy/utils";
import Pagination from "@chappy/components/Pagination";
import VideoTile from "@/components/VideoTile";

/**
 * Lists live streams for users who are logged in and videos for everyone.
 *
 * @property {boolean} isLoggedIn True if the user is logged in.
 * @property {object} pagination Information for page links.
 * @property {Array<object>} streams The current live streams.
 * @property {Array<object>} videos The videos on this page.
 * @param {InputProps} param0
 * @returns {JSX.Element} The contents of Index view.
 */
export default function Index({ isLoggedIn, pagination, streams = [], videos }) {
    documentTitle("Home");
    return (
        <div className="container my-4">
            <section className="mb-5" aria-labelledby="live-heading">
                <h1 id="live-heading" className="h4">Live now</h1>
                {!isLoggedIn && (
                    <p><a href={route("auth.login")}>Log in</a> to watch live streams.</p>
                )}
                {isLoggedIn && streams.length === 0 && <p className="text-body-secondary">No one is live right now.</p>}
                {streams.length > 0 && (
                    <div className="d-flex flex-wrap gap-2">
                        {streams.map((stream) => (
                            <a key={stream.id} href={route("stream.watch", [stream.id])} className="btn btn-outline-danger">
                                <span className="badge text-bg-danger me-2">Live</span>{stream.username}
                            </a>
                        ))}
                    </div>
                )}
            </section>

            <section aria-labelledby="videos-heading">
                <h1 id="videos-heading" className="h4">Videos</h1>
                {videos.length === 0
                    ? <p className="text-body-secondary">There are no videos yet.</p>
                    : (
                        <>
                            <div className="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-4 g-4 mb-4">
                                {videos.map((video) => (
                                    <div className="col" key={video.id}><VideoTile video={video} /></div>
                                ))}
                            </div>
                            <Pagination pagination={pagination} />
                        </>
                    )
                }
            </section>
        </div>
    );
}
