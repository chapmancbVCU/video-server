import React from "react";
import { 
    CSRFInput,
    documentTitle,
    DisplayErrors,
    route,
    SubmitTag,
    Text,
    TextArea
} from "@chappy/utils";


function Create({ errors, thumbnails, video }) {
    documentTitle('Video Upload');
    console.log(thumbnails);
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
                    <div className="col-md-12 text-end">
                        <SubmitTag label={"Update"} inputAttrs={{className: 'btn btn-primary'}}/>
                    </div>
                </form>
            </div>

        </div>
        
    );
}        
export default Create;