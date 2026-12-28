import React from "react";
import { 
    CSRFInput,
    documentTitle,
    DisplayErrors,
    route,
    Select,
    SubmitTag,
    Text,
    TextArea
} from "@chappy/utils";
import ThumbnailPicker from "@/components/ThumbnailPicker";
import VideoConversion from "@/components/VideoConversion";

function Create({ conversion, errors, thumbnails, video }) {
    documentTitle('Video Update');

    return (
        <div className="row align-items-center justify-content-center mb-5">
            <div className="col-lg-10 bg-light p-3">
                <div className="d-flex justify-content-end">
                    <a href={route('video.index')} className="btn btn-sm btn-outline-info mb-3 ms-auto align-self-right">Videos</a>
                </div>
                <h1 className="text-center">New Video Details</h1>
                <hr />
                <form className="form" action="" method="post" encType="multipart/form-data">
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
                    <Select
                        label="Who can watch"
                        name="visibility"
                        value={Number(video.is_public) === 1 ? "public" : "private"}
                        options={{ public: "Public: everyone", private: "Private: only you" }}
                        inputAttrs={{ className: 'form-select' }}
                        divAttrs={{ className: 'form-group mb-3' }}
                    />

                    <hr className="my-4"/>
                    <div className="row g-4">
                        <div className="col-md-6">
                            <VideoConversion videoId={video.id} initial={conversion} />
                        </div>
                        <div className="col-md-6">
                            <ThumbnailPicker thumbnails={thumbnails} />
                        </div>
                    </div>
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