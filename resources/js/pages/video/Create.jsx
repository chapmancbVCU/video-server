import React from "react";
import { 
    CSRFInput,
    documentTitle,
    DisplayErrors,
    env,
    route,
    SubmitTag,
    Text,
    TextArea,
    asset
} from "@chappy/utils";


function Create({ activeThumbnail, errors, thumbnails, video }) {
    documentTitle('Video Upload');
    const activeUrl =  activeThumbnail.url;
    const bucket = env('VITE_S3_BUCKET');
    console.log(activeUrl)
    console.log(bucket);
    const url = bucket + activeUrl;
    console.log("URL:" + url)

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

                    <hr />
                    <h2 className="text-center">Thumbnail</h2>
                    {url && (
                        <img src={asset(url)}
                            className="img-thumbnail mx-auto my-5 d-block w-50 rounded border border-primary shadow-lg"
                            loading="lazy"
                        />
                    )}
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