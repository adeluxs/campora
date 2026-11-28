"use client";

import { useState } from "react";
import { call } from "@/lib/client";

type Upload = { video_id: string; upload: { url: string; method: string; provider: string } };

/** Direct-to-provider upload: the file never passes through our servers. */
export function CreateFlow({ categories, campus }: { categories: { id: number; name: string }[]; campus: { id: string; short_name: string } | null }) {
  const [file, setFile] = useState<File | null>(null);
  const [progress, setProgress] = useState(0);
  const [stage, setStage] = useState<"pick" | "uploading" | "details" | "done">("pick");
  const [videoId, setVideoId] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  const start = async () => {
    if (!file) return;
    setError(null);
    const duration = await probeDuration(file);
    const res = await call<Upload>("/videos/upload-sessions", "POST", { file_name: file.name, mime_type: file.type || "video/mp4", size_bytes: file.size, duration_seconds: duration });
    if (!res.success) return setError(res.error?.message ?? "Upload could not start.");
    setVideoId(res.data.video_id);
    setStage("uploading");
    try {
      await sendFile(res.data.upload.url, res.data.upload.method, file, setProgress);
      await call(`/videos/${res.data.video_id}/uploaded`, "POST");
      setStage("details");
    } catch {
      setError("Upload interrupted. Check your connection and try again.");
      setStage("pick");
    }
  };

  const publish = async (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (!videoId) return;
    const fd = new FormData(e.currentTarget);
    const payload: Record<string, unknown> = {
      caption: fd.get("caption"),
      category_id: fd.get("category_id") ? Number(fd.get("category_id")) : null,
      visibility: fd.get("visibility"),
      comment_permission: fd.get("comment_permission"),
    };
    if (campus && fd.get("tag_campus")) payload.university_id = campus.id;
    const upd = await call(`/videos/${videoId}`, "PATCH", payload);
    if (!upd.success) return setError(upd.error?.message ?? "Could not save details.");
    const pub = await call(`/videos/${videoId}/publish`, "POST");
    if (!pub.success) return setError(pub.error?.message ?? "Could not publish.");
    setStage("done");
  };

  if (stage === "done") {
    return (
      <div className="auth">
        <h1>Sent for publishing ✨</h1>
        <p className="muted">Your video goes live as soon as processing and safety checks finish. You&apos;ll get a notification.</p>
        <a href="/create" className="btn primary block">Post another</a>
      </div>
    );
  }

  return (
    <div className="auth">
      <h1>New video</h1>
      {stage === "pick" && (
        <>
          <label className="dropzone">
            <input type="file" accept="video/mp4,video/quicktime" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
            <span>{file ? file.name : "Choose a video (15 sec – 3 min, MP4 or MOV)"}</span>
          </label>
          <button className="btn primary block" disabled={!file} onClick={start}>Upload</button>
        </>
      )}
      {stage === "uploading" && (
        <div className="progress" role="progressbar" aria-valuenow={progress} aria-valuemin={0} aria-valuemax={100}>
          <span style={{ width: `${progress}%` }} />
          <small>{progress}% uploaded — keep this page open</small>
        </div>
      )}
      {stage === "details" && (
        <form onSubmit={publish}>
          <label>Caption<textarea name="caption" maxLength={2200} rows={3} placeholder="Say something. Add #hashtags and @mentions." /></label>
          <label>Category
            <select name="category_id" defaultValue="">
              <option value="">Choose a category</option>
              {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
          </label>
          {campus && <label className="check"><input type="checkbox" name="tag_campus" defaultChecked /> Post to {campus.short_name} campus</label>}
          <label>Who can watch
            <select name="visibility" defaultValue="public"><option value="public">Everyone</option><option value="followers">Followers</option><option value="private">Only me</option></select>
          </label>
          <label>Who can comment
            <select name="comment_permission" defaultValue="everyone"><option value="everyone">Everyone</option><option value="followers">Followers</option><option value="nobody">No one</option></select>
          </label>
          <button className="btn primary block">Publish</button>
        </form>
      )}
      {error && <p className="error" role="alert">{error}</p>}
    </div>
  );
}

export function BecomeCreatorButton() {
  return (
    <button
      type="button"
      className="btn block"
      onClick={async () => {
        const r = await call("/me/creator", "POST");
        if (r.success) window.location.reload();
      }}
    >
      Continue as independent creator
    </button>
  );
}

function probeDuration(file: File): Promise<number | undefined> {
  return new Promise((resolve) => {
    const v = document.createElement("video");
    v.preload = "metadata";
    v.onloadedmetadata = () => { URL.revokeObjectURL(v.src); resolve(Number.isFinite(v.duration) ? Math.round(v.duration) : undefined); };
    v.onerror = () => resolve(undefined);
    v.src = URL.createObjectURL(file);
  });
}

function sendFile(url: string, method: string, file: File, onProgress: (n: number) => void): Promise<void> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open(method, url);
    xhr.upload.onprogress = (e) => e.lengthComputable && onProgress(Math.round((e.loaded / e.total) * 100));
    xhr.onload = () => (xhr.status < 400 ? resolve() : reject(new Error(String(xhr.status))));
    xhr.onerror = () => reject(new Error("network"));
    if (method === "POST") {
      const fd = new FormData(); // Cloudflare Stream direct creator upload
      fd.append("file", file);
      xhr.send(fd);
    } else {
      xhr.setRequestHeader("Content-Type", file.type || "video/mp4"); // Mux direct upload
      xhr.send(file);
    }
  });
}
