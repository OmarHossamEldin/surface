use makepad_widgets::*;
mod native_plugins;
use serde::{Deserialize, Serialize};
use std::{
    collections::{HashMap, HashSet},
    ffi::{c_char, c_int, CStr, CString},
    marker::PhantomData,
    path::Path,
    ptr,
    rc::Rc,
};
#[cfg(not(target_os = "android"))]
use std::io::{self, Write};

extern "C" {
    fn surface_php_start(path: *const c_char) -> c_int;
    fn surface_php_render(
        id: *const c_char,
        id_len: usize,
        event: *const c_char,
        kind: c_int,
        value: *const c_char,
        value_len: usize,
        number: f64,
    ) -> *mut c_char;
    fn surface_php_free(value: *mut c_char);
    fn surface_php_stop();
}

#[derive(Debug, Deserialize, Serialize)]
struct Snapshot {
    version: u32,
    #[serde(default)]
    window: WindowConfig,
    root: Node,
}
#[derive(Debug, Deserialize, Serialize)]
struct WindowConfig {
    title: String,
    width: u32,
    height: u32,
}
impl Default for WindowConfig {
    fn default() -> Self {
        Self {
            title: "SurfacePHP".into(),
            width: 1024,
            height: 768,
        }
    }
}
#[derive(Debug, Deserialize, Serialize)]
struct Node {
    id: String,
    #[serde(rename = "type")]
    kind: Kind,
    props: Props,
    children: Vec<Node>,
}
#[derive(Debug, Clone, Copy, PartialEq, Eq, Deserialize, Serialize)]
#[serde(rename_all = "lowercase")]
enum Kind {
    Column,
    Row,
    Text,
    Button,
    Input,
    Checkbox,
    Slider,
    Progress,
    Spacer,
}
#[derive(Debug, Default, Deserialize, Serialize)]
struct Props {
    #[serde(skip_serializing_if = "Option::is_none")]
    text: Option<String>,
    #[serde(skip_serializing_if = "Option::is_none")]
    value: Option<Value>,
    #[serde(skip_serializing_if = "Option::is_none")]
    placeholder: Option<String>,
    #[serde(skip_serializing_if = "Option::is_none")]
    spacing: Option<f64>,
    #[serde(skip_serializing_if = "Option::is_none")]
    padding: Option<f64>,
    #[serde(skip_serializing_if = "Option::is_none")]
    min: Option<f64>,
    #[serde(skip_serializing_if = "Option::is_none")]
    max: Option<f64>,
    #[serde(skip_serializing_if = "Option::is_none")]
    step: Option<f64>,
    #[serde(skip_serializing_if = "Option::is_none")]
    size: Option<f64>,
    #[serde(rename = "fontSize", skip_serializing_if = "Option::is_none")]
    font_size: Option<f64>,
    #[serde(skip_serializing_if = "Option::is_none")]
    disabled: Option<bool>,
}
#[derive(Debug, Deserialize, Serialize)]
#[serde(untagged)]
enum Value {
    String(String),
    Bool(bool),
    Number(f64),
}
impl Props {
    fn number(&self) -> f64 {
        match self.value {
            Some(Value::Number(value)) => value,
            _ => 0.0,
        }
    }
    fn slider_bounds(&self) -> (f64, f64, f64) {
        (
            self.min.unwrap_or(0.0),
            self.max.unwrap_or(100.0),
            self.step.unwrap_or(1.0),
        )
    }
    fn slider_value(&self, value: f64) -> f64 {
        let (min, max, step) = self.slider_bounds();
        let value = value.clamp(min, max);
        if step > 0.0 && value != max {
            (min + ((value - min) / step).round() * step).clamp(min, max)
        } else {
            value
        }
    }
    fn progress_fraction(&self) -> f64 {
        let (min, max, _) = self.slider_bounds();
        (self.number() - min) / (max - min)
    }
}
impl Node {
    fn validate(&self, ids: &mut HashSet<String>) -> Result<(), String> {
        if self.id.is_empty() || !ids.insert(self.id.clone()) {
            return Err(format!("Invalid or duplicate node id: {:?}", self.id));
        }
        if !matches!(self.kind, Kind::Row | Kind::Column) && !self.children.is_empty() {
            return Err(format!("Leaf node has children: {}", self.id));
        }
        if matches!(
            (&self.kind, &self.props.value),
            (Kind::Input, Some(Value::Bool(_) | Value::Number(_)))
                | (Kind::Checkbox, Some(Value::String(_) | Value::Number(_)))
                | (
                    Kind::Slider | Kind::Progress,
                    Some(Value::String(_) | Value::Bool(_))
                )
        ) {
            return Err(format!("Invalid value for {}", self.id));
        }
        if matches!(self.kind, Kind::Slider | Kind::Progress) {
            let (min, max, step) = self.props.slider_bounds();
            if min >= max
                || !(max - min).is_finite()
                || !matches!(self.props.value, Some(Value::Number(v)) if v >= min && v <= max)
                || (self.kind == Kind::Slider && (step <= 0.0 || !((max - min) / step).is_finite()))
            {
                return Err(format!(
                    "Invalid numeric control value, bounds or step: {}",
                    self.id
                ));
            }
        }
        if (self.kind == Kind::Spacer && self.props.size.is_some_and(|size| size < 0.0))
            || (self.kind == Kind::Text
                && self
                    .props
                    .font_size
                    .is_some_and(|size| size <= 0.0 || !(size as f32).is_finite()))
        {
            return Err(format!("Invalid size for {}", self.id));
        }
        for child in &self.children {
            child.validate(ids)?;
        }
        Ok(())
    }
    #[cfg(not(target_os = "android"))]
    fn first_button(&self) -> Option<&str> {
        if self.kind == Kind::Button && !self.props.disabled.unwrap_or(false) {
            Some(&self.id)
        } else {
            self.children.iter().find_map(Node::first_button)
        }
    }
}

struct Php(PhantomData<Rc<()>>);
impl Php {
    fn start(path: &Path) -> Result<Self, String> {
        let path = path.canonicalize().map_err(|e| e.to_string())?;
        let path = CString::new(path.as_os_str().as_encoded_bytes()).map_err(|e| e.to_string())?;
        native_plugins::configure();
        if unsafe { surface_php_start(path.as_ptr()) } == 0 {
            return Err("Failed to start PHP application".into());
        }
        Ok(Self(PhantomData))
    }
    fn render(&self, event: Option<(&str, &str, Option<&Value>)>) -> Result<Snapshot, String> {
        let raw = unsafe {
            match event {
                None => surface_php_render(ptr::null(), 0, ptr::null(), 0, ptr::null(), 0, 0.0),
                Some((id, event, value)) => {
                    let event = CString::new(event).map_err(|e| e.to_string())?;
                    let (kind, value, number) = match value {
                        None => (0, "", 0.0),
                        Some(Value::String(s)) => (1, s.as_str(), 0.0),
                        Some(Value::Bool(false)) => (2, "", 0.0),
                        Some(Value::Bool(true)) => (3, "", 0.0),
                        Some(Value::Number(n)) => (4, "", *n),
                    };
                    surface_php_render(
                        id.as_ptr().cast(),
                        id.len(),
                        event.as_ptr(),
                        kind,
                        value.as_ptr().cast(),
                        value.len(),
                        number,
                    )
                }
            }
        };
        if raw.is_null() {
            return Err(
                "PHP application did not return a snapshot (exception, bailout, or invalid return)"
                    .into(),
            );
        }
        let result = unsafe {
            serde_json::from_slice::<Snapshot>(CStr::from_ptr(raw).to_bytes())
                .map_err(|e| e.to_string())
        };
        unsafe { surface_php_free(raw) };
        let snapshot = result?;
        if snapshot.version != 1 {
            return Err(format!("Unsupported snapshot version {}", snapshot.version));
        }
        if snapshot.window.title.trim().is_empty()
            || snapshot.window.title.contains('\0')
            || !(1..=16384).contains(&snapshot.window.width)
            || !(1..=16384).contains(&snapshot.window.height)
        {
            return Err("Invalid window title or dimensions".into());
        }
        snapshot.root.validate(&mut HashSet::new())?;
        Ok(snapshot)
    }
}
impl Drop for Php {
    fn drop(&mut self) {
        unsafe { surface_php_stop() }
    }
}

live_design! {
    use link::theme::*;
    use link::shaders::*;
    use link::widgets::*;
    DrawProgress = {{DrawProgress}} {
        fn pixel(self) -> vec4 {
            return mix(#444, #49a9ef, 1.0 - step(self.fraction, self.pos.x));
        }
    }
    SurfaceTree = {{SurfaceTree}} {
        width: Fill, height: Fill,
        label: <Label> {},
        button: <Button> {},
        input: <TextInput> {width: 220},
        checkbox: <CheckBox> {},
        slider: <Slider> {width: 220, precision: 6},
        default_font_size: (THEME_FONT_SIZE_P),
        progress: <DrawProgress> {}
    }
    App = {{App}} {
        ui: <Root> {
            main_window = <Window> {
                window: {title: "SurfacePHP"}
                body = <View> {
                    flow: Down,
                    error = <Label> {text: ""}
                    tree = <SurfaceTree> {}
                }
            }
        }
    }
}

#[derive(Live, LiveHook, LiveRegister)]
#[repr(C)]
struct DrawProgress {
    #[deref]
    draw_super: DrawQuad,
    #[live]
    fraction: f32,
}

#[derive(Live, Widget, LiveHook)]
pub struct SurfaceTree {
    #[walk]
    walk: Walk,
    #[rust]
    #[redraw]
    area: Area,
    #[live]
    label: Option<LivePtr>,
    #[live]
    button: Option<LivePtr>,
    #[live]
    input: Option<LivePtr>,
    #[live]
    checkbox: Option<LivePtr>,
    #[live]
    slider: Option<LivePtr>,
    #[live]
    default_font_size: f64,
    #[live]
    progress: DrawProgress,
    #[rust]
    root: Option<Node>,
    #[rust]
    widgets: HashMap<String, (Kind, WidgetRef)>,
}
impl SurfaceTree {
    fn reconcile(&mut self, cx: &mut Cx, root: Node) {
        let mut old = std::mem::take(&mut self.widgets);
        self.reconcile_node(cx, &root, &mut old);
        self.root = Some(root);
        self.redraw(cx);
    }
    fn reconcile_node(
        &mut self,
        cx: &mut Cx,
        node: &Node,
        old: &mut HashMap<String, (Kind, WidgetRef)>,
    ) {
        let template = match node.kind {
            Kind::Text => self.label,
            Kind::Button => self.button,
            Kind::Input => self.input,
            Kind::Checkbox => self.checkbox,
            Kind::Slider => self.slider,
            _ => None,
        };
        if template.is_some() {
            let widget = old
                .remove(&node.id)
                .filter(|(kind, _)| *kind == node.kind)
                .map(|(_, widget)| widget)
                .unwrap_or_else(|| WidgetRef::new_from_ptr(cx, template));
            let text = node.props.text.as_deref().unwrap_or("");
            match node.kind {
                Kind::Input => {
                    let value = match &node.props.value {
                        Some(Value::String(s)) => s.as_str(),
                        _ => "",
                    };
                    if widget.text() != value {
                        widget.set_text(cx, value);
                    }
                    let input = widget.as_text_input();
                    let placeholder = node.props.placeholder.as_deref().unwrap_or("");
                    if input.empty_text() != placeholder {
                        input.set_empty_text(cx, placeholder.to_owned());
                    }
                }
                Kind::Checkbox => {
                    if widget.text() != text {
                        widget.set_text(cx, text);
                    }
                    let checkbox = widget.as_check_box();
                    let active = matches!(node.props.value, Some(Value::Bool(true)));
                    if checkbox.active(cx) != active {
                        checkbox.set_active(cx, active);
                    }
                }
                Kind::Slider => {
                    let (min, max, _) = node.props.slider_bounds();
                    let slider = widget.as_slider();
                    let previous = slider.value();
                    widget.apply_over(cx, live! {min: (min), max: (max)});
                    let value = node.props.number();
                    if let Some(mut inner) = slider.borrow_mut() {
                        let before = inner.value();
                        inner.set_value(cx, value);
                        if before == value && previous != Some(value) {
                            inner.update_text_input(cx);
                        }
                    };
                }
                Kind::Text => {
                    let size = node.props.font_size.unwrap_or(self.default_font_size);
                    widget.apply_over(cx, live! {draw_text: {text_style: {font_size: (size)}}});
                    if widget.text() != text {
                        widget.set_text(cx, text);
                    }
                }
                Kind::Button => {
                    let disabled = node.props.disabled.unwrap_or(false);
                    if widget.disabled(cx) != disabled {
                        widget.set_disabled(cx, disabled);
                    }
                    widget.as_button().set_enabled(cx, !disabled);
                    if widget.text() != text {
                        widget.set_text(cx, text);
                    }
                }
                _ => (),
            }
            self.widgets.insert(node.id.clone(), (node.kind, widget));
        }
        for child in &node.children {
            self.reconcile_node(cx, child, old);
        }
    }
    fn draw_node(
        &mut self,
        cx: &mut Cx2d,
        scope: &mut Scope,
        node: &Node,
        root: bool,
        horizontal: bool,
    ) {
        if let Some((_, widget)) = self.widgets.get(&node.id) {
            widget.draw_all(cx, scope);
            return;
        }
        if node.kind == Kind::Spacer {
            let size = Size::Fixed(node.props.size.unwrap_or(0.0));
            cx.walk_turtle(Walk {
                width: if horizontal { size } else { Size::Fixed(0.0) },
                height: if horizontal { Size::Fixed(0.0) } else { size },
                ..Default::default()
            });
            return;
        }
        if node.kind == Kind::Progress {
            let fraction = node.props.progress_fraction() as f32;
            self.progress.fraction = fraction;
            self.progress.draw_walk(
                cx,
                Walk {
                    width: Size::Fixed(220.0),
                    height: Size::Fixed(8.0),
                    ..Default::default()
                },
            );
            return;
        }
        let padding = node.props.padding.unwrap_or(0.0).max(0.0);
        cx.begin_turtle(
            Walk {
                width: if root { Size::Fill } else { Size::Fit },
                height: Size::Fit,
                ..Default::default()
            },
            Layout {
                flow: if node.kind == Kind::Row {
                    Flow::Right
                } else {
                    Flow::Down
                },
                padding: Padding {
                    top: padding,
                    left: padding,
                    right: padding,
                    bottom: padding,
                },
                spacing: node.props.spacing.unwrap_or(0.0).max(0.0),
                ..Default::default()
            },
        );
        for child in &node.children {
            self.draw_node(cx, scope, child, false, node.kind == Kind::Row);
        }
        cx.end_turtle();
    }
    fn events(&self, actions: &Actions) -> Vec<(String, &'static str, Option<Value>)> {
        fn collect(
            tree: &SurfaceTree,
            node: &Node,
            actions: &Actions,
            events: &mut Vec<(String, &'static str, Option<Value>)>,
        ) {
            if let Some((kind, widget)) = tree.widgets.get(&node.id) {
                match kind {
                    Kind::Button
                        if !node.props.disabled.unwrap_or(false)
                            && widget.as_button().clicked(actions) =>
                    {
                        events.push((node.id.clone(), "click", None))
                    }
                    Kind::Input => {
                        if let Some(value) = widget.as_text_input().changed(actions) {
                            events.push((node.id.clone(), "change", Some(Value::String(value))));
                        }
                    }
                    Kind::Checkbox => {
                        if let Some(value) = widget.as_check_box().changed(actions) {
                            events.push((node.id.clone(), "change", Some(Value::Bool(value))));
                        }
                    }
                    Kind::Slider => {
                        if let Some(value) = widget.as_slider().slided(actions) {
                            let value = node.props.slider_value(value);
                            events.push((node.id.clone(), "change", Some(Value::Number(value))));
                        }
                    }
                    _ => (),
                }
            }
            for child in &node.children {
                collect(tree, child, actions, events);
            }
        }
        let mut events = Vec::new();
        if let Some(root) = &self.root {
            collect(self, root, actions, &mut events);
        }
        events
    }
}
impl Widget for SurfaceTree {
    fn handle_event(&mut self, cx: &mut Cx, event: &Event, scope: &mut Scope) {
        for (_, widget) in self.widgets.values() {
            widget.handle_event(cx, event, scope);
        }
    }
    fn draw_walk(&mut self, cx: &mut Cx2d, scope: &mut Scope, walk: Walk) -> DrawStep {
        cx.begin_turtle(walk, Layout::default());
        if let Some(root) = self.root.take() {
            self.draw_node(cx, scope, &root, true, false);
            self.root = Some(root);
        }
        cx.end_turtle_with_area(&mut self.area);
        DrawStep::done()
    }
}
mod gui {
    use super::*;
    #[cfg(not(any(target_os = "linux", target_os = "windows")))]
    app_main!(App);

    #[cfg(any(target_os = "linux", target_os = "windows"))]
    pub fn app_main() {
        use std::{cell::RefCell, rc::Rc};

        if Cx::pre_start() {
            return;
        }
        let app = Rc::new(RefCell::new(None));
        let mut cx = Cx::new(Box::new(move |cx, event| {
            if let Event::Startup = event {
                *app.borrow_mut() = App::new_main(cx);
            }
            if let Event::LiveEdit = event {
                app.borrow_mut().update_main(cx);
            }
            if let Some(app) = &mut *app.borrow_mut() {
                app.handle_event(cx, event);
            }
        }));
        App::register_main_module(&mut cx);
        if let Some(path) = std::env::var_os("SURFACE_MAKEPAD_PACKAGE_DIR") {
            cx.live_registry.borrow_mut().package_root = Some(path.to_string_lossy().into_owned());
        }
        cx.init_websockets("");
        live_design(&mut cx);
        cx.init_cx_os();
        Cx::event_loop(Rc::new(RefCell::new(cx)));
    }
}
#[derive(Live, LiveHook)]
pub struct App {
    #[live]
    ui: WidgetRef,
    #[rust]
    php: Option<Php>,
}
impl LiveRegister for App {
    fn live_register(cx: &mut Cx) {
        makepad_widgets::live_design(cx);
    }
}
impl App {
    fn update(&mut self, cx: &mut Cx, event: Option<(&str, &str, Option<&Value>)>) {
        match self.php.as_ref().unwrap().render(event) {
            Ok(snapshot) => {
                if event.is_none() {
                    let window = snapshot.window;
                    let title = window.title.as_str();
                    let size = vec2(window.width as f32, window.height as f32);
                    self.ui.widget(id!(main_window)).apply_over(
                        cx,
                        live! {
                            window: {title: (title), inner_size: (size)}
                        },
                    );
                }
                self.ui.label(id!(error)).set_text(cx, "");
                if let Some(mut tree) = self.ui.widget(id!(tree)).borrow_mut::<SurfaceTree>() {
                    tree.reconcile(cx, snapshot.root);
                }
            }
            Err(error) => self.ui.label(id!(error)).set_text(cx, &error),
        }
    }
}
impl MatchEvent for App {
    fn handle_startup(&mut self, cx: &mut Cx) {
        #[cfg(not(any(target_os = "android", target_os = "ios", target_os = "tvos")))]
        let path = std::env::args_os().nth(1).expect("application path");
        #[cfg(any(target_os = "ios", target_os = "tvos"))]
        let path = match apple_application_path() {
            Ok(path) => path.into_os_string(),
            Err(error) => {
                self.ui.label(id!(error)).set_text(cx, &error);
                return;
            }
        };
        #[cfg(target_os = "android")]
        let path = match cx.os_type() {
            OsType::Android(params) => Path::new(&params.cache_path)
                .join("surface-app/app/main.php")
                .into_os_string(),
            _ => {
                self.ui.label(id!(error)).set_text(cx, "Android startup parameters missing");
                return;
            }
        };
        match Php::start(Path::new(&path)) {
            Ok(php) => {
                self.php = Some(php);
                self.update(cx, None);
            }
            Err(error) => self.ui.label(id!(error)).set_text(cx, &error),
        }
    }
    fn handle_actions(&mut self, cx: &mut Cx, actions: &Actions) {
        if self.php.is_none() {
            return;
        }
        let events = self
            .ui
            .widget(id!(tree))
            .borrow::<SurfaceTree>()
            .map(|tree| tree.events(actions))
            .unwrap_or_default();
        for (id, event, value) in events {
            self.update(cx, Some((&id, event, value.as_ref())));
        }
    }
}
#[cfg(any(target_os = "ios", target_os = "tvos"))]
fn apple_application_path() -> Result<std::path::PathBuf, String> {
    let executable = std::env::current_exe().map_err(|error| error.to_string())?;
    let bundle = executable.parent().ok_or("Application bundle unavailable")?;
    let home = std::env::var_os("HOME").ok_or("Application data directory unavailable")?;
    let data = if cfg!(target_os = "tvos") {
        Path::new(&home).join("Library/Caches/SurfacePHP")
    } else {
        Path::new(&home).join("Library/Application Support/SurfacePHP")
    };
    std::fs::create_dir_all(&data).map_err(|error| error.to_string())?;
    std::env::set_var("SURFACE_DATA_DIR", data);
    Ok(bundle.join("surface-app/app/main.php"))
}
impl AppMain for App {
    fn handle_event(&mut self, cx: &mut Cx, event: &Event) {
        self.match_event(cx, event);
        self.ui.handle_event(cx, event, &mut Scope::empty());
    }
}
#[cfg(not(target_os = "android"))]
fn print_snapshot(snapshot: &Snapshot) -> Result<bool, String> {
    let json = serde_json::to_string(snapshot).map_err(|e| e.to_string())?;
    match writeln!(io::stdout().lock(), "{json}") {
        Ok(()) => Ok(true),
        Err(error) if error.kind() == io::ErrorKind::BrokenPipe => Ok(false),
        Err(error) => Err(error.to_string()),
    }
}
#[cfg(not(target_os = "android"))]
pub fn desktop_main() {
    #[cfg(any(target_os = "ios", target_os = "tvos"))]
    {
        gui::app_main();
        return;
    }
    let args: Vec<_> = std::env::args_os().collect();
    if args.len() == 3 && args[1] == "--check" {
        let result = (|| {
            let php = Php::start(Path::new(&args[2]))?;
            let mut snapshot = php.render(None)?;
            if !print_snapshot(&snapshot)? {
                return Ok(());
            }
            for _ in 0..2 {
                if let Some(id) = snapshot.root.first_button() {
                    snapshot = php.render(Some((id, "click", None)))?;
                    if !print_snapshot(&snapshot)? {
                        break;
                    }
                } else {
                    break;
                }
            }
            Ok::<_, String>(())
        })();
        if let Err(error) = result {
            eprintln!("{error}");
            std::process::exit(1);
        }
    } else if (args.len() == 5 || args.len() == 6) && args[1] == "--event" {
        let result = (|| {
            let php = Php::start(Path::new(&args[2]))?;
            let id = args[3].to_str().ok_or("Invalid UTF-8 node id")?;
            let event = args[4].to_str().ok_or("Invalid UTF-8 event")?;
            let value = match (event, args.get(5)) {
                ("click", None) => None,
                ("change", Some(json)) => Some(
                    serde_json::from_str::<Value>(json.to_str().ok_or("Invalid UTF-8 value")?)
                        .map_err(|e| e.to_string())?,
                ),
                _ => {
                    return Err(
                        "Expected click or change with a JSON string, boolean or number".into(),
                    )
                }
            };
            php.render(None)?;
            let snapshot = php.render(Some((id, event, value.as_ref())))?;
            print_snapshot(&snapshot)?;
            Ok::<_, String>(())
        })();
        if let Err(error) = result {
            eprintln!("{error}");
            std::process::exit(1);
        }
    } else if args.len() == 2 {
        gui::app_main();
    } else {
        eprintln!("Usage: surface [--check] app.php | surface --event app.php id click|change [json-value]");
        std::process::exit(2);
    }
}

#[cfg(all(test, not(target_os = "android")))]
mod tests {
    use super::*;

    fn parse(json: &str) -> Node {
        serde_json::from_str(json).unwrap()
    }

    #[test]
    fn controls_and_styles_round_trip() {
        let node = parse(
            r#"{"id":"root","type":"row","props":{},"children":[
            {"id":"s","type":"slider","props":{"value":2.5,"min":1,"max":4,"step":0.5},"children":[]},
            {"id":"p","type":"progress","props":{"value":50},"children":[]},
            {"id":"gap","type":"spacer","props":{"size":12},"children":[]},
            {"id":"t","type":"text","props":{"text":"Hello","fontSize":18},"children":[]},
            {"id":"b","type":"button","props":{"disabled":true},"children":[]}
        ]}"#,
        );
        node.validate(&mut HashSet::new()).unwrap();
        assert_eq!(node.first_button(), None);
        let json = serde_json::to_value(&node).unwrap();
        assert_eq!(json["children"][0]["props"]["value"], 2.5);
        assert_eq!(json["children"][3]["props"]["fontSize"], 18.0);
        assert_eq!(json["children"][4]["props"]["disabled"], true);
        assert_eq!(node.children[0].props.slider_value(2.7), 2.5);
        assert_eq!(node.children[0].props.slider_value(10.0), 4.0);
        assert_eq!(node.children[1].props.progress_fraction(), 0.5);
        let progress = parse(
            r#"{"id":"p","type":"progress","props":{"value":15,"min":10,"max":30},"children":[]}"#,
        );
        progress.validate(&mut HashSet::new()).unwrap();
        assert_eq!(progress.props.progress_fraction(), 0.25);
    }

    #[test]
    fn invalid_control_values_and_ranges() {
        for json in [
            r#"{"id":"s","type":"slider","props":{"value":true},"children":[]}"#,
            r#"{"id":"s","type":"slider","props":{"min":1,"max":1},"children":[]}"#,
            r#"{"id":"s","type":"slider","props":{"step":-1},"children":[]}"#,
            r#"{"id":"s","type":"progress","props":{"value":"0.5"},"children":[]}"#,
            r#"{"id":"s","type":"progress","props":{"value":101},"children":[]}"#,
            r#"{"id":"s","type":"progress","props":{"value":1,"min":1,"max":1},"children":[]}"#,
            r#"{"id":"s","type":"input","props":{"value":0.5},"children":[]}"#,
            r#"{"id":"s","type":"checkbox","props":{"value":1},"children":[]}"#,
        ] {
            assert!(parse(json).validate(&mut HashSet::new()).is_err(), "{json}");
        }
    }

    #[test]
    fn numeric_event_passes_through_php_as_double() {
        let php = Php::start(Path::new(concat!(
            env!("CARGO_MANIFEST_DIR"),
            "/runtime/tests/numeric_event.php"
        )))
        .unwrap();
        php.render(None).unwrap();
        let snapshot = php
            .render(Some(("s", "change", Some(&Value::Number(2.5)))))
            .unwrap();
        assert_eq!(snapshot.root.children[1].props.number(), 2.5);
        let snapshot = php
            .render(Some(("s", "change", Some(&Value::Number(2.0)))))
            .unwrap();
        assert_eq!(snapshot.root.children[1].props.number(), 2.0);
    }
}
