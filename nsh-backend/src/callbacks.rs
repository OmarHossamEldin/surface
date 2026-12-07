//! Native callbacks remain on the PHP worker; Rust handles carry only their IDs.
use crate::{nsh_bridge::JsonHost, Dispatcher, SurfaceEvent};
use nsh_core::element::{self as e, CallbackHandle, Exception, JsCall, JsHost, JsIn, JsRaw};
use serde_json::{json, Value};
use std::{cell::RefCell, collections::HashMap, rc::Rc};

struct PhpCallback {
    id: String,
    dispatcher: Dispatcher,
}

struct RetainedValue(Value);

impl CallbackHandle for RetainedValue {
    fn call_now(&self, call: JsCall) {
        call.reply(Err(Exception::from(
            "Retained value is not a function".to_owned(),
        )));
    }

    fn post(&self, call: JsCall) {
        self.call_now(call);
    }

    fn value(&self, host: &dyn JsHost) -> Option<JsRaw> {
        host.json(&self.0).ok()
    }
}

pub(crate) fn retain(value: Value) -> Rc<dyn CallbackHandle> {
    resolve(&value).unwrap_or_else(|| Rc::new(RetainedValue(value)))
}

fn run(id: &str, dispatcher: &Dispatcher, mut call: JsCall) {
    let host = JsonHost::default();
    let args = match call.args(&host) {
        Ok(args) => args
            .into_iter()
            .map(|arg| host.event_data_json(arg))
            .collect::<Vec<_>>(),
        Err(error) => {
            call.reply(Err(Exception::from(error.to_string())));
            return;
        }
    };
    match (dispatcher.0)(SurfaceEvent {
        id: id.to_owned(),
        name: "__nsh_callback",
        value: Some(json!(args)),
    }) {
        Ok(node) => {
            let value = node.props.get("value").cloned().unwrap_or(Value::Null);
            let raw = host.json(&value).expect("JSON callback reply");
            call.reply(Ok(JsIn::new(&host, raw)));
        }
        Err(error) => call.reply(Err(Exception::from(error))),
    }
}

impl CallbackHandle for PhpCallback {
    fn call_now(&self, call: JsCall) {
        run(&self.id, &self.dispatcher, call);
    }
    fn post(&self, call: JsCall) {
        let id = self.id.clone();
        let dispatcher = self.dispatcher.clone();
        e::after_answer(move || run(&id, &dispatcher, call));
    }
    fn value(&self, host: &dyn JsHost) -> Option<JsRaw> {
        host.json(&json!({"$nshCallback":self.id})).ok()
    }
}

#[derive(Default)]
struct Functions {
    next: u64,
    values: HashMap<String, Rc<dyn Fn()>>,
}

#[derive(Default)]
struct FunctionState(Rc<RefCell<Functions>>);

fn functions() -> Option<Rc<RefCell<Functions>>> {
    e::try_global::<FunctionState>().map(|state| state.with_untracked(|state| state.0.clone()))
}

pub(crate) fn store(function: Box<dyn Fn()>) -> Result<Value, String> {
    let functions = functions().ok_or("Native functions require an NSH engine")?;
    let mut state = functions.borrow_mut();
    state.next += 1;
    let id = state.next.to_string();
    state.values.insert(id.clone(), Rc::from(function));
    Ok(json!({"$nshFunction":id}))
}

struct NativeCallback(Rc<dyn Fn()>);
impl CallbackHandle for NativeCallback {
    fn call_now(&self, call: JsCall) {
        (self.0)();
        let host = JsonHost::default();
        call.reply(Ok(JsIn::new(&host, host.undefined())));
    }
    fn post(&self, call: JsCall) {
        let function = self.0.clone();
        e::after_answer(move || NativeCallback(function).call_now(call));
    }
}

pub(crate) fn resolve(value: &Value) -> Option<Rc<dyn CallbackHandle>> {
    if let Some(id) = value.get("$nshCallback").and_then(Value::as_str) {
        return Some(Rc::new(PhpCallback {
            id: id.to_owned(),
            dispatcher: crate::renderers::dispatcher()?,
        }));
    }
    let id = value.get("$nshFunction")?.as_str()?;
    let functions = functions()?;
    let function = functions.borrow().values.get(id)?.clone();
    Some(Rc::new(NativeCallback(function)))
}

pub(crate) fn invoke(method: &str, args: &[Value]) -> Result<Value, String> {
    let id = args
        .first()
        .and_then(|value| value.get("$nshFunction"))
        .and_then(Value::as_str)
        .ok_or("Expected a native function handle")?;
    let functions = functions().ok_or("Native functions require an NSH engine")?;
    if method == "Function.dispose" {
        functions
            .borrow_mut()
            .values
            .remove(id)
            .ok_or("Unknown native function")?;
    } else {
        let function = functions
            .borrow()
            .values
            .get(id)
            .cloned()
            .ok_or("Unknown native function")?;
        function();
    }
    Ok(Value::Null)
}

#[cfg(test)]
#[test]
fn typed_callback_returns_php_value() {
    let runtime = e::Runtime::default();
    let _entered = runtime.enter();
    let _ = e::create_root(|| {
        crate::renderers::install(Some(Dispatcher(std::sync::Arc::new(|event| {
            assert_eq!(event.id, "callback-id");
            assert_eq!(event.name, "__nsh_callback");
            assert_eq!(event.value.unwrap(), json!(["input"]));
            let mut node = crate::Node::default();
            node.props.insert("value".into(), json!("output"));
            Ok(node)
        }))));
        let host = JsonHost::with_call(&[json!({"$nshCallback":"callback-id"})], None);
        let callback =
            <e::Callback<String, String> as e::Arg>::from_js(JsIn::new(&host, host.arg(0)))
                .unwrap();
        assert_eq!(callback.call("input".to_owned()).unwrap(), "output");
    });
}
