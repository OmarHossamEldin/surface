//! Engine-owned handles to the Rust classes registered by NSH.
use nsh_core::element::{self as e, ClassDef, ClassInstance, MemberCall, MemberKind};
use serde_json::{json, Value};
use std::{
    cell::RefCell,
    collections::HashMap,
    rc::Rc,
    sync::{Arc, OnceLock},
};

#[derive(Default)]
struct Instances {
    next: u64,
    values: HashMap<String, Rc<dyn ClassInstance>>,
}

#[derive(Default)]
struct Classes(Rc<RefCell<Instances>>);

fn instances() -> Result<Rc<RefCell<Instances>>, String> {
    e::try_global::<Classes>()
        .map(|state| state.with_untracked(|state| state.0.clone()))
        .ok_or_else(|| "Native classes require an NSH engine".into())
}

pub(crate) fn store(instance: Rc<dyn ClassInstance>) -> Result<Value, String> {
    let instances = instances()?;
    let mut state = instances.borrow_mut();
    let class = instance.def().name;
    let existing = state
        .values
        .iter()
        .find(|(_, value)| Rc::ptr_eq(value, &instance))
        .map(|(id, _)| id.clone());
    let id = existing.unwrap_or_else(|| {
        state.next += 1;
        let id = state.next.to_string();
        state.values.insert(id.clone(), instance);
        id
    });
    Ok(json!({"$nshClass":id, "class":class}))
}

pub(crate) fn resolve(value: &Value) -> Option<Rc<dyn ClassInstance>> {
    let id = value.get("$nshClass")?.as_str()?;
    let instances = instances().ok()?;
    let instance = instances.borrow().values.get(id)?.clone();
    (!instance.disposed()).then_some(instance)
}

fn specs() -> &'static Vec<(String, Arc<e::ClassSpec>)> {
    static SPECS: OnceLock<Vec<(String, Arc<e::ClassSpec>)>> = OnceLock::new();
    SPECS.get_or_init(|| {
        let base = nsh_base::registry();
        let extra = nsh_extra::registry();
        let mut result = Vec::new();
        for registry in base
            .sets()
            .into_iter()
            .chain(extra.sets().into_iter())
            .chain(nsh_core::runtime::registries().iter())
        {
            let namespace = registry
                .namespace()
                .or_else(|| registry.specifier())
                .unwrap_or("nsh");
            result.extend(
                registry
                    .class_specs()
                    .into_iter()
                    .map(|spec| (namespace.to_owned(), spec)),
            );
        }
        result
    })
}

fn definition(name: &str) -> Result<&'static ClassDef, String> {
    let mut matches = specs()
        .iter()
        .filter(|(namespace, spec)| {
            spec.name == name || format!("{namespace}.{}", spec.name) == name
        })
        .map(|(_, spec)| spec.def);
    let def = matches
        .next()
        .ok_or_else(|| format!("Unknown NSH class '{name}'"))?;
    if matches.any(|other| (other.type_id)() != (def.type_id)()) {
        return Err(format!(
            "Ambiguous NSH class '{name}'; use its module-qualified name"
        ));
    }
    Ok(def)
}

pub fn catalog() -> Value {
    json!(specs()
        .iter()
        .map(|(module, spec)| json!({
            "module":module, "name":spec.name,
            "members":spec.members.iter().map(|member| json!({
                "name":member.name, "kind":format!("{:?}",member.kind).to_lowercase(),
                "async":member.is_async, "returns":member.returns,
                "parameters":member.params.iter().map(|(name,kind,optional)| json!({
                    "name":name,"type":kind,"optional":optional
                })).collect::<Vec<_>>()
            })).collect::<Vec<_>>()
        }))
        .collect::<Vec<_>>())
}

fn string(args: &[Value], index: usize) -> Result<&str, String> {
    args.get(index)
        .and_then(Value::as_str)
        .ok_or_else(|| format!("Argument {} must be a string", index + 1))
}

pub(crate) async fn invoke(method: &str, args: &[Value]) -> Result<Value, String> {
    let (def, receiver, kind, name, arguments) = match method {
        "Class.new" => (
            definition(string(args, 0)?)?,
            None,
            MemberKind::Constructor,
            "",
            &args[1..],
        ),
        "Class.static" => (
            definition(string(args, 0)?)?,
            None,
            MemberKind::Static,
            string(args, 1)?,
            &args[2..],
        ),
        "Class.call" | "Class.get" | "Class.set" => {
            let receiver = args.first().ok_or("Missing native class handle")?;
            let instance = resolve(receiver).ok_or("Unknown or disposed native class handle")?;
            let kind = match method {
                "Class.get" => MemberKind::Getter,
                "Class.set" => MemberKind::Setter,
                _ => MemberKind::Method,
            };
            (
                instance.def(),
                Some(receiver),
                kind,
                string(args, 1)?,
                &args[2..],
            )
        }
        "Class.dispose" => {
            let id = args
                .first()
                .and_then(|value| value.get("$nshClass"))
                .and_then(Value::as_str)
                .ok_or("Expected native class handle")?;
            let instances = instances()?;
            let instance = instances
                .borrow()
                .values
                .get(id)
                .cloned()
                .ok_or("Unknown native class handle")?;
            instance.dispose()?;
            instances.borrow_mut().values.remove(id);
            return Ok(Value::Null);
        }
        _ => return Err(format!("Unknown NSH class operation '{method}'")),
    };
    let member = def
        .members
        .iter()
        .find(|member| {
            member.kind == kind && (kind == MemberKind::Constructor || member.name == name)
        })
        .ok_or_else(|| format!("NSH class '{}' has no {:?} '{name}'", def.name, kind))?;
    let host = crate::nsh_bridge::JsonHost::with_call(arguments, receiver);
    match member.call {
        MemberCall::Sync(call) => {
            let raw = call(&host).map_err(|error| error.to_string())?;
            Ok(host.json_of(raw).unwrap_or(Value::Null))
        }
        MemberCall::Async(call) | MemberCall::Start(call) => {
            let start = call(&host).map_err(|error| error.to_string())?;
            let result = start().await.map_err(|error| error.to_string())?;
            let result = result
                .to_js_value(&host)
                .map_err(|error| error.to_string())?;
            Ok(host.event_data_json(result))
        }
    }
}
