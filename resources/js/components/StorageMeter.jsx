import React from "react";

/**
 * Describes a number of bytes.
 */
const formatSize = (bytes) => {
    const gigabytes = bytes / 1024 ** 3;
    return gigabytes >= 1 ? `${gigabytes.toFixed(1)} GB` : `${Math.round(bytes / 1024 ** 2)} MB`;
};

/**
 * Shows how much storage the user is using.
 *
 * @property {object} storage The number of bytes that are used and allowed.
 * @param {InputProps} param0
 * @returns {JSX.Element} The amount and a progress bar.
 */
export default function StorageMeter({ storage }) {
    const { limit, used } = storage;
    const percent = limit > 0 ? Math.min(100, Math.round((used / limit) * 100)) : 100;
    const color = percent >= 90 ? "bg-danger" : percent >= 75 ? "bg-warning" : "bg-primary";
    return (
        <div className="mb-3">
            <p className="small text-body-secondary mb-1">{formatSize(used)} of {formatSize(limit)} used</p>
            <div className="progress" style={{ height: "6px" }} role="progressbar" aria-label="Storage used"
                aria-valuenow={percent} aria-valuemin="0" aria-valuemax="100">
                <div className={`progress-bar ${color}`} style={{ width: `${percent}%` }} />
            </div>
        </div>
    );
}
