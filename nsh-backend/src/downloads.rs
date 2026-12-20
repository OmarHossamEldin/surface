//! Keep NSH decision handles on the engine thread, scoped to their WebView.
use crate::{EventSink, SurfaceEvent};
use nsh_core::{
    element::{self as e, WebView},
    webview::{DownloadDestination, WebDownload, WebDownloadPending, WebDownloadState},
};
use serde_json::{json, Value};
use std::{cell::RefCell, collections::HashMap, path::Path, rc::Rc};

#[derive(Clone)]
enum Transfer {
    Pending(WebDownloadPending),
    Active(WebDownload),
}

type Transfers = Rc<RefCell<HashMap<String, Transfer>>>;
#[derive(Default)]
struct Views(Rc<RefCell<HashMap<String, Transfers>>>);

pub(crate) fn bind(
    mut view: WebView,
    id: &str,
    sink: &EventSink,
    manual: bool,
    report: bool,
) -> WebView {
    let transfers = Transfers::default();
    let views = e::global::<Views>().with_untracked(|v| v.0.clone());
    views.borrow_mut().insert(id.to_owned(), transfers.clone());
    let owner = transfers.clone();
    let key = id.to_owned();
    e::cleanup(move || {
        let mut map = views.borrow_mut();
        if map.get(&key).is_some_and(|t| Rc::ptr_eq(t, &owner)) {
            map.remove(&key);
        }
    });
    // Merely registering this listener disables automatic downloads in NSH.
    if manual {
        let (sink, id, transfers) = (sink.clone(), id.to_owned(), transfers.clone());
        view = view.on_download_pending(move |d: &WebDownloadPending| {
            transfers.borrow_mut().insert(d.id.clone(), Transfer::Pending(d.clone()));
            sink(SurfaceEvent {
                id: id.clone(),
                name: "downloadPending",
                value: Some(json!({"id":d.id,"url":d.url,"filename":d.filename,
                    "source":d.source.as_str(),"mimeType":d.mime_type,"bytes":d.bytes,"method":d.method})),
            });
        });
    }
    let (sink, id) = (sink.clone(), id.to_owned());
    view.on_download(move |d: &WebDownload| {
        if d.state == WebDownloadState::Started {
            transfers.borrow_mut().insert(d.id.clone(), Transfer::Active(d.clone()));
        } else {
            transfers.borrow_mut().remove(&d.id);
        }
        if report {
            sink(SurfaceEvent {
                id: id.clone(),
                name: "download",
                value: Some(json!({"id":d.id,"state":d.state.to_string(),"url":d.url,
                    "filename":d.filename,"path":d.path,"bytes":d.bytes,"message":d.message,
                    "source":d.source.as_str(),"code":d.code,"reason":d.reason.map(|r|r.as_str())})),
            });
        }
    })
}

fn destination(args: &[Value]) -> Result<DownloadDestination, String> {
    let path = args
        .get(2)
        .and_then(Value::as_str)
        .map(Path::new)
        .filter(|p| p.is_absolute() && p.file_name().is_some())
        .ok_or("Expected an absolute download file path")?;
    let overwrite = match args.get(3) {
        None => false,
        Some(v) => v.as_bool().ok_or("Expected a boolean overwrite flag")?,
    };
    Ok(DownloadDestination::new(path).overwrite(overwrite))
}

pub(crate) async fn decide(
    method: &str,
    view: &str,
    id: &str,
    args: &[Value],
) -> Result<Value, String> {
    let transfer = e::global::<Views>()
        .with_untracked(|views| views.0.borrow().get(view)?.borrow().get(id).cloned())
        .ok_or("Unknown WebView download")?;
    match (method, transfer) {
        ("WebView.acceptDownload", Transfer::Pending(d)) => d.accept(destination(args)?).await?,
        ("WebView.cancelDownload", Transfer::Pending(d)) => d.cancel().await?,
        ("WebView.cancelDownload", Transfer::Active(d)) => d.cancel().await?,
        _ => return Err("Download is already active".into()),
    }
    Ok(Value::Null)
}

#[test]
fn destination_requires_absolute_file_and_explicit_boolean() {
    assert!(destination(&[json!("view"), json!("id"), json!("relative")]).is_err());
    let path = std::env::temp_dir().join("download.pdf");
    let mut args = vec![json!("view"), json!("id"), json!(path)];
    assert!(destination(&args).is_ok());
    args.push(json!("false"));
    assert!(destination(&args).is_err());
}
