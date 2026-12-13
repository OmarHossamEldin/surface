//! PHP render callbacks, adapted to NSH's typed Rust Renderer values.
use crate::{nsh_bridge::native_json, Dispatcher, EventSink, Node, SurfaceEvent};
use nsh_core::element::{self as e, AnyElement, AnyValue, JsValue, Renderer};
use serde_json::json;

#[derive(Default)]
struct RenderDispatcher(Option<Dispatcher>);

#[derive(Clone, Default)]
struct RenderSequence(u64);

#[derive(Clone, Default)]
struct RenderRevision(u64);

pub(crate) fn install(dispatcher: Option<Dispatcher>) {
    e::global::<RenderDispatcher>().set(RenderDispatcher(dispatcher));
}

pub(crate) fn refresh() {
    e::global::<RenderRevision>().update(|revision| revision.0 += 1);
}

pub(crate) fn dispatcher() -> Option<Dispatcher> {
    e::global::<RenderDispatcher>().with_untracked(|state| state.0.clone())
}

fn rendered_error(instance: &str, message: String) -> Node {
    eprintln!("nsh renderer: {message}");
    Node::from_json(&json!({
        "id": format!("@nsh:{instance}:error"), "type": "text",
        "props": {"text": message, "class": "text-red-500"}
    }))
    .unwrap()
}

fn render_value(
    host: String,
    name: String,
    data: serde_json::Value,
    sink: EventSink,
) -> AnyElement {
    let Some(dispatcher) = e::global::<RenderDispatcher>().with_untracked(|state| state.0.clone())
    else {
        return crate::error_element("NSH render callback requires a PHP dispatcher");
    };
    let sequence = e::global::<RenderSequence>();
    sequence.update(|sequence| sequence.0 += 1);
    let instance = sequence.with_untracked(|sequence| sequence.0.to_string());

    let release = dispatcher.clone();
    let release_instance = instance.clone();
    e::cleanup(move || {
        let _ = (release.0)(SurfaceEvent {
            id: String::new(),
            name: "__nsh_release",
            value: Some(json!({"instance": release_instance})),
        });
    });

    let revision = e::global::<RenderRevision>();
    e::each(
        move || {
            revision.with(|revision| revision.0);
            let event = SurfaceEvent {
                id: host.clone(),
                name: "__nsh_render",
                value: Some(json!({"instance": instance, "renderer": name, "data": data})),
            };
            let node =
                (dispatcher.0)(event).unwrap_or_else(|error| rendered_error(&instance, error));
            vec![node]
        },
        crate::stable_key,
        move |node, _| crate::render_stable_node(node, &sink),
    )
}

fn typed<T: JsValue + Clone + PartialEq + 'static>(
    id: &str,
    name: &str,
    sink: &EventSink,
) -> AnyValue {
    let id = id.to_owned();
    let name = name.to_owned();
    let sink = sink.clone();
    AnyValue::new(Some(Renderer::<T>::new(move |value| {
        match native_json(value) {
            Ok(data) => render_value(id.clone(), name.clone(), data, sink.clone()),
            Err(error) => crate::error_element(format!("NSH renderer argument: {error}")),
        }
    })))
}

/// These are precisely the Renderer<T> props in the pinned NSH Base
/// registry. Props::set checks the erased value's actual Rust type.
pub(crate) fn value(
    component: &str,
    name: &str,
    id: &str,
    sink: &EventSink,
) -> Result<AnyValue, String> {
    use b::dock as d;
    use b::text_view as t;
    use nsh_base as b;
    let value = match (component, name) {
        ("Calendar" | "DatePicker", "renderItem") => typed::<b::CalendarEntry>(id, name, sink),
        ("Combobox" | "Select", "renderItem") => typed::<b::SelectEntry>(id, name, sink),
        ("Combobox" | "Select", "renderGroup") => typed::<b::SelectGroup>(id, name, sink),
        ("Command", "renderItem") => typed::<b::CommandEntry>(id, name, sink),
        ("Command", "renderGroup") => typed::<b::CommandGroup>(id, name, sink),
        ("DataTable", "renderCell") => typed::<b::DataTableCell>(id, name, sink),
        ("DataTable", "renderHeaderCell") => typed::<b::DataTableHeaderCell>(id, name, sink),
        ("DatePicker" | "TimeField", "renderSegment") => {
            typed::<b::TimeFieldSegmentEntry>(id, name, sink)
        }
        #[cfg(feature = "editor")]
        ("DiffView", "renderSeparator") => typed::<b::DiffSeparator>(id, name, sink),
        #[cfg(feature = "editor")]
        ("DiffView", "renderHunkActions") => typed::<b::DiffHunk>(id, name, sink),
        #[cfg(feature = "editor")]
        ("DiffView", "renderAnnotation") => typed::<b::DiffAnnotation>(id, name, sink),
        #[cfg(feature = "editor")]
        ("DiffView", "renderAddAnnotation") => typed::<b::DiffLineRange>(id, name, sink),
        #[cfg(feature = "editor")]
        ("DiffView", "renderFileHeader") => typed::<b::DiffFile>(id, name, sink),
        ("DockArea", "renderPanel") => typed::<d::DockPanel>(id, name, sink),
        (
            "DockArea",
            "renderTab" | "renderToolbar" | "renderTabBarPrefix" | "renderDragPreview",
        ) => typed::<d::DockTab>(id, name, sink),
        ("DockArea", "renderDropIndicator") => typed::<d::DockDropIndicator>(id, name, sink),
        ("DockArea", "renderDock") => typed::<d::DockInfo>(id, name, sink),
        ("DockArea", "renderEmpty") => typed::<d::DockPlacement>(id, name, sink),
        ("DockArea" | "ResizablePanelGroup", "renderHandle") => {
            typed::<b::ResizeHandleContext>(id, name, sink)
        }
        #[cfg(feature = "editor")]
        ("Editor", "renderBlock") => typed::<b::EditorBlock>(id, name, sink),
        #[cfg(feature = "emoji-picker")]
        ("EmojiPicker", "renderItem") => typed::<b::EmojiEntry>(id, name, sink),
        #[cfg(feature = "emoji-picker")]
        ("EmojiPicker", "renderGroup") => typed::<b::EmojiGroup>(id, name, sink),
        ("MenuList", "renderItem") => typed::<b::MenuListEntry>(id, name, sink),
        ("Pagination", "renderItem") => typed::<b::PaginationItemState>(id, name, sink),
        ("Slider", "renderThumb") => typed::<b::SliderThumbContext>(id, name, sink),
        ("TextView", "renderCustom") => typed::<t::CustomNode>(id, name, sink),
        ("TextView", "renderCodeBlock") => typed::<t::CodeBlock>(id, name, sink),
        ("TextView", "renderCodeBlockAction") => typed::<t::TextViewCodeAction>(id, name, sink),
        ("TextView", "renderTableActions") => typed::<t::Table>(id, name, sink),
        ("TextView", "renderMath") => typed::<t::TextViewMath>(id, name, sink),
        ("TextView", "renderImage") => {
            typed::<e::InContext<t::Image, t::TextViewImageContext>>(id, name, sink)
        }
        ("Tree", "renderItem") => typed::<b::TreeEntry>(id, name, sink),
        _ => {
            return Err(format!(
                "NSH component '{component}' has no renderer '{name}'"
            ))
        }
    };
    Ok(value)
}
