import { CSRFInput, DisplayErrors, FileSelector, route, SubmitTag } from "@chappy/utils";
import React, { useState } from "react";
import StorageMeter from "@/components/StorageMeter";

function Upload({ errors, storage, video }) {
    const [message, setMessage] = useState(null);

    // The server checks this too, but only after the entire file is sent.
    const checkSize = (event) => {
        const file = event.target.files[0];
        const isTooLarge = file && storage && file.size > storage.limit - storage.used;
        setMessage(isTooLarge ? "You do not have enough storage for this video. Delete a video to make space." : null);
        if (isTooLarge) event.target.value = "";
    };

    return (
        <div className="row align-items-center justify-content-center mb-5">
            <div className="col-md-6 bg-light p-3">
                <h1 className="text-center">Upload</h1>
                <hr />
                {storage && <StorageMeter storage={storage} />}
                {message && <div className="alert alert-warning" role="alert">{message}</div>}
                <form className="form" action="" method="post" encType="multipart/form-data">
                    <CSRFInput />
                    <DisplayErrors errors={errors} />
                    <FileSelector
                        label="Select a video"
                        name="videoName"
                        inputAttrs={{className: 'form-control', onChange: checkSize, accept: 'video/mp4 video/x-msvideo video/x-ms-wmv video/webm video/ogg video/quicktime video/x-flv'}}
                        divAttrs={{className: 'form-group mb-3'}}
                    />
                    <div className="col-md-12 text-end">
                        <a href={route('video.index')} className="btn btn-default">Cancel</a>
                        <SubmitTag label={"Submit"} inputAttrs={{className: 'btn btn-primary'}}/>
                    </div>
                </form>
            </div>
        </div>
    );
}        
export default Upload;