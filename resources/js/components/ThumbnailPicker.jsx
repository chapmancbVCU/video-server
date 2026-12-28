import React, { useEffect, useRef, useState } from "react";
import { asset } from "@chappy/utils";

const ALLOWED_TYPES = ["image/png", "image/jpeg", "image/gif"];
const MAX_SIZE = 5 * 1024 * 1024;
const UPLOAD = "upload";

/**
 * One thumbnail that can be selected.  The radio button is hidden but still 
 * works with a keyboard and is submitted with the form.
 */
function Tile({ checked, label, onSelect, saved, src, value }) {
    const id = `thumbnail-${value}`;
    return (
        <div className="position-relative">
            <input type="radio" className="btn-check" name="thumbnail" id={id} value={value}
                checked={checked} onChange={() => onSelect(value)} />
            <label htmlFor={id} className={`btn d-block p-1 border border-3 ${checked ? "border-primary" : "border-secondary-subtle"}`}
                style={{ "--bs-btn-focus-shadow-rgb": "13, 110, 253" }}>
                <span className="ratio ratio-16x9 d-block bg-dark">
                    <img src={src} alt="" className="object-fit-contain" />
                </span>
                <span className="small text-body">{label}{saved && " (current)"}</span>
                {checked && (
                    <span className="badge text-bg-primary position-absolute top-0 end-0 m-2" aria-hidden="true">&#10003;</span>
                )}
            </label>
        </div>
    );
}

/**
 * Chooses the thumbnail for a video or uploads a new one.  Nothing is saved 
 * until the form that contains it is submitted.
 *
 * @property {Array<object>} thumbnails The thumbnails for the video.
 * @param {InputProps} param0
 * @returns {JSX.Element} The thumbnails.
 */
export default function ThumbnailPicker({ thumbnails = [] }) {
    const savedId = String(thumbnails.find((thumbnail) => Number(thumbnail.active) === 1)?.id ?? "");
    const [selected, setSelected] = useState(savedId);
    const [preview, setPreview] = useState(null);
    const [error, setError] = useState(null);
    const fileInput = useRef(null);
    const hasCustom = thumbnails.some((thumbnail) => Number(thumbnail.custom) === 1);

    // Release the previous image when it is replaced.
    useEffect(() => () => {
        if (preview) URL.revokeObjectURL(preview);
    }, [preview]);

    const chooseFile = (event) => {
        const file = event.target.files[0];
        let message = null;
        if (file && !ALLOWED_TYPES.includes(file.type)) message = "Choose a PNG, JPEG, or GIF image.";
        else if (file && file.size > MAX_SIZE) message = "Choose an image that is 5MB or smaller.";

        setError(message);
        if (!file || message) {
            event.target.value = "";
            setPreview(null);
            if (selected === UPLOAD) setSelected(savedId);
            return;
        }
        setPreview(URL.createObjectURL(file));
        setSelected(UPLOAD);
    };

    let frame = 0;
    return (
        <fieldset>
            <legend className="h5 text-center">Thumbnail</legend>
            <div className="row row-cols-2 g-2">
                {thumbnails.map((thumbnail) => {
                    const id = String(thumbnail.id);
                    const isCustom = Number(thumbnail.custom) === 1;
                    return (
                        <div className="col" key={id}>
                            <Tile value={id} checked={selected === id} saved={savedId === id} onSelect={setSelected}
                                label={isCustom ? "Your image" : `Frame ${++frame}`}
                                src={asset("media/" + thumbnail.url, true)} />
                        </div>
                    );
                })}
                {preview && (
                    <div className="col">
                        <Tile value={UPLOAD} checked={selected === UPLOAD} onSelect={setSelected}
                            label="New image" src={preview} />
                    </div>
                )}
            </div>

            <div className="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2">
                <button type="button" className="btn btn-sm btn-outline-secondary" onClick={() => fileInput.current.click()}>
                    {preview ? "Choose a different image" : hasCustom ? "Replace your image" : "Upload an image"}
                </button>
                <span className="small" role="status">
                    {selected !== savedId && "Not saved yet. Select Update to save."}
                </span>
            </div>
            <input ref={fileInput} type="file" name="thumbnailFile" className="d-none" accept={ALLOWED_TYPES.join(",")}
                aria-label="Thumbnail image" onChange={chooseFile} />
            {error && <div className="alert alert-warning mt-2 mb-0" role="alert">{error}</div>}
        </fieldset>
    );
}
