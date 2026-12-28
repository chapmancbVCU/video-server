import React from "react";
import { 
    CSRFInput,
    documentTitle,
    DisplayErrors,
    route,
    SubmitTag,
    Text,
    TextArea,
    asset
} from "@chappy/utils";
import VideoConversion from "@/components/VideoConversion";

function Create({ activeThumbnail, conversion, errors, thumbnails, video }) {
    documentTitle('Video Update');
    const thumbnailUrl = activeThumbnail
    ? asset('media/' + activeThumbnail.url, true)
    : null;

    return (
        <div className="row align-items-center justify-content-center mb-5">
            <div className="col-md-6 bg-light p-3">
                <div className="d-flex justify-content-end">
                    <a href={route('video.index')} className="btn btn-sm btn-outline-info mb-3 ms-auto align-self-right">Videos</a>
                </div>
                <h1 className="text-center">New Video Details</h1>
                <hr />
                <form className="form" action="" method="post">
                    <CSRFInput />
                    <DisplayErrors errors={errors} />
                    <Text 
                        label="Title"
                        name="title"
                        value={video.title}
                        inputAttrs={{className: 'form-control input-sm'}}
                        divAttrs={{className: 'form-group mb-3'}}
                    />
                    <TextArea
                        label="Description"
                        name="description"
                        value={video.description || ""}
                        inputAttrs={{className: 'form-control input-sm', rows: '5'}}
                        divAttrs={{ className: 'form-group mb-3' }}
                    />

                    <hr className="my-4"/>
                    <h2 className="text-center">Thumbnail</h2>
                    {thumbnailUrl && (
                        <img src={thumbnailUrl}
                            alt="Video thumbnail"
                            className="img-thumbnail mx-auto my-3 d-block w-50 rounded border border-primary shadow-lg"
                            loading="lazy"
                        />
                    )}
                    <VideoConversion videoId={video.id} initial={conversion} />
                    <hr />
                    <div className="col-md-12 text-end">
                        <SubmitTag label={"Update"} inputAttrs={{className: 'btn btn-primary'}}/>
                    </div>
                </form>
            </div>

        </div>
        
    );
}        
export default Create;