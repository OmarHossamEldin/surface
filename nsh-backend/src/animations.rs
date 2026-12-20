//! Named native animated values. PHP changes targets, NSH runs the frames.
use nsh_core::element::{self as e, AnimatedValue, Easing, Element, Owner};
use serde_json::{json, Value};
use std::{cell::RefCell, collections::HashMap, rc::Rc};

#[derive(Default)]
struct Values(Rc<RefCell<HashMap<String, (Owner, AnimatedValue)>>>);

#[derive(Default)]
struct Derived(Rc<RefCell<HashMap<String, (Owner, e::AnimatedNode)>>>);

#[derive(Default)]
struct Compositions(Rc<RefCell<HashMap<String, e::Animation>>>);

#[derive(Default)]
struct Motions(Rc<RefCell<HashMap<String, (Owner, e::Motion)>>>);

fn motions() -> Rc<RefCell<HashMap<String, (Owner, e::Motion)>>> {
    e::global::<Motions>().with_untracked(|state| state.0.clone())
}

fn motion(id: &str) -> e::Motion {
    let motions = motions();
    if let Some((_, motion)) = motions.borrow().get(id) {
        return *motion;
    }
    let (owner, motion) = e::create_root(e::motion);
    motions.borrow_mut().insert(id.to_owned(), (owner, motion));
    motion
}

fn compositions() -> Rc<RefCell<HashMap<String, e::Animation>>> {
    e::global::<Compositions>().with_untracked(|state| state.0.clone())
}

fn composition(spec: &Value, depth: usize) -> Result<e::Animation, String> {
    if depth > 32 {
        return Err("Animation nesting exceeds 32 levels".into());
    }
    let kind = spec
        .get("type")
        .and_then(Value::as_str)
        .ok_or("Missing animation type")?;
    let number = |name: &str| {
        spec.get(name)
            .and_then(parse_number)
            .ok_or_else(|| format!("Invalid animation {name}"))
    };
    let duration = || {
        number("duration").and_then(|value| {
            if value >= 0.0 {
                Ok(value)
            } else {
                Err("Negative animation duration".into())
            }
        })
    };
    let target = || {
        get(spec
            .get("id")
            .and_then(Value::as_str)
            .ok_or("Missing animation id")?)
    };
    match kind {
        "timing" => Ok(e::Animation::timing(
            &target()?,
            number("to")?,
            e::Timing::new(duration()?, Easing::EaseInOut),
        )),
        "spring" => Ok(e::Animation::spring(
            &target()?,
            number("to")?,
            e::Spring::default(),
        )),
        "delay" => Ok(e::Animation::delay(duration()?)),
        "sequence" | "parallel" | "stagger" => {
            let steps = spec
                .get("steps")
                .and_then(Value::as_array)
                .ok_or("Missing animation steps")?
                .iter()
                .map(|step| composition(step, depth + 1))
                .collect::<Result<Vec<_>, _>>()?;
            Ok(match kind {
                "sequence" => e::Animation::sequence(steps),
                "parallel" => e::Animation::parallel(steps),
                _ => e::Animation::stagger(duration()?, steps),
            })
        }
        "loop" => {
            let iterations = spec
                .get("iterations")
                .filter(|v| !v.is_null())
                .map(|v| {
                    v.as_u64()
                        .and_then(|n| u32::try_from(n).ok())
                        .ok_or("Invalid iteration count")
                })
                .transpose()?;
            Ok(
                composition(spec.get("step").ok_or("Missing loop animation")?, depth + 1)?
                    .looped(iterations),
            )
        }
        _ => Err(format!("Unknown animation type '{kind}'")),
    }
}

fn derived() -> Rc<RefCell<HashMap<String, (Owner, e::AnimatedNode)>>> {
    e::global::<Derived>().with_untracked(|state| state.0.clone())
}

pub(crate) fn node(id: &str) -> Result<e::AnimatedNode, String> {
    if let Some((_, node)) = derived().borrow().get(id) {
        return Ok(*node);
    }
    Ok(*get(id)?.node())
}

pub(crate) fn canvas_arg(value: &Value) -> Result<e::CanvasArg, String> {
    if let Some(id) = value.get("animation").and_then(Value::as_str) {
        return Ok(e::CanvasArg::from(&node(id)?));
    }
    parse_number(value)
        .map(e::CanvasArg::from)
        .ok_or("Expected finite number or animation binding".into())
}

fn values() -> Rc<RefCell<HashMap<String, (Owner, AnimatedValue)>>> {
    e::global::<Values>().with_untracked(|values| values.0.clone())
}

pub(crate) fn get(id: &str) -> Result<AnimatedValue, String> {
    values()
        .borrow()
        .get(id)
        .map(|(_, value)| *value)
        .ok_or_else(|| format!("Unknown NSH animated value '{id}'"))
}

fn create(id: &str, initial: f32) -> AnimatedValue {
    let values = values();
    if let Some((_, value)) = values.borrow().get(id) {
        return *value;
    }
    let (owner, value) = e::create_root(|| e::animated_value(initial));
    values.borrow_mut().insert(id.to_owned(), (owner, value));
    value
}

fn parse_number(value: &Value) -> Option<f32> {
    value.as_f64().map(|n| n as f32).filter(|n| n.is_finite())
}

pub(crate) fn bind<E: Element>(mut element: E, bindings: Option<&Value>) -> Result<E, String> {
    let Some(bindings) = bindings else {
        return Ok(element);
    };
    let bindings = bindings.as_object().ok_or("animations must be an object")?;
    for (property, spec) in bindings {
        if property == "motion" {
            let id = spec.as_str().ok_or("Motion binding needs a name")?;
            element = element.bind_motion(&motion(id));
            continue;
        }
        let (id, initial) = match spec {
            Value::String(id) => (id.as_str(), None),
            Value::Object(spec) => (
                spec.get("id")
                    .and_then(Value::as_str)
                    .ok_or("Animation binding needs an id")?,
                spec.get("initial")
                    .map(|v| parse_number(v).ok_or("Invalid animation initial value"))
                    .transpose()?,
            ),
            _ => return Err("Invalid animation binding".into()),
        };
        let value = match initial {
            Some(initial) => *create(id, initial).node(),
            None => node(id)?,
        };
        element = match property.as_str() {
            "opacity" => element.bind_opacity(&value),
            "translateX" => element.bind_translate_x(&value),
            "translateY" => element.bind_translate_y(&value),
            "scale" => element.bind_scale(&value),
            "rotate" => element.bind_rotate(&value),
            "stickyTop" => element.bind_sticky_top(&value),
            "stickyLeft" => element.bind_sticky_left(&value),
            "backgroundColor" => element.bind_background(&value),
            "borderColor" => element.bind_border_color(&value),
            "color" => element.bind_color(&value),
            _ => return Err(format!("Unsupported animated property '{property}'")),
        };
    }
    Ok(element)
}

pub(crate) async fn invoke(method: &str, args: &[Value]) -> Result<Value, String> {
    if method == "Animation.motionPresets" {
        return Ok(json!(e::MotionPreset::ALL
            .iter()
            .map(|p| p.name())
            .collect::<Vec<_>>()));
    }
    let id = args
        .first()
        .and_then(Value::as_str)
        .filter(|id| !id.is_empty())
        .ok_or("Animation needs an id")?;
    let num = |i| {
        args.get(i)
            .and_then(parse_number)
            .ok_or_else(|| format!("Invalid animation argument {i}"))
    };
    match method {
        "Animation.motionPlay" => {
            let preset = args
                .get(1)
                .and_then(Value::as_str)
                .and_then(e::MotionPreset::parse)
                .ok_or("Unknown motion preset")?;
            Ok(json!(motion(id).play(preset).await))
        }
        "Animation.motionStop" => {
            motion(id).stop();
            Ok(Value::Null)
        }
        "Animation.motionReset" => {
            motion(id).reset();
            Ok(Value::Null)
        }
        "Animation.motionDispose" => {
            if let Some((owner, motion)) = motions().borrow_mut().remove(id) {
                motion.stop();
                owner.dispose();
            }
            Ok(Value::Null)
        }
        "Animation.create" => {
            if derived().borrow().contains_key(id) {
                return Err("Animation name already belongs to a derived node".into());
            }
            create(id, num(1)?);
            Ok(json!(id))
        }
        "Animation.dispose" => {
            if let Some((owner, _)) = derived().borrow_mut().remove(id) {
                owner.dispose();
            }
            if let Some((owner, value)) = values().borrow_mut().remove(id) {
                value.stop();
                owner.dispose();
            }
            Ok(Value::Null)
        }
        "Animation.set" => {
            get(id)?.set(num(1)?);
            Ok(Value::Null)
        }
        "Animation.stop" => {
            get(id)?.stop();
            Ok(json!(get(id)?.value().await))
        }
        "Animation.value" => Ok(json!(get(id)?.value().await)),
        "Animation.compose" => {
            let animation = composition(args.get(1).ok_or("Missing animation composition")?, 0)?;
            if let Some(previous) = compositions().borrow_mut().insert(id.to_owned(), animation) {
                previous.stop();
            }
            Ok(json!(id))
        }
        "Animation.startComposition"
        | "Animation.stopComposition"
        | "Animation.resetComposition"
        | "Animation.disposeComposition" => {
            let animation = compositions()
                .borrow()
                .get(id)
                .cloned()
                .ok_or("Unknown animation composition")?;
            match method {
                "Animation.startComposition" => return Ok(json!(animation.start().await)),
                "Animation.resetComposition" => animation.reset(),
                "Animation.disposeComposition" => {
                    animation.stop();
                    compositions().borrow_mut().remove(id);
                }
                _ => animation.stop(),
            }
            Ok(Value::Null)
        }
        "Animation.derive" => {
            if values().borrow().contains_key(id) || derived().borrow().contains_key(id) {
                return Err("Animation name already exists".into());
            }
            let source = node(
                args.get(1)
                    .and_then(Value::as_str)
                    .ok_or("Missing source animation")?,
            )?;
            let operation = args
                .get(2)
                .and_then(Value::as_str)
                .ok_or("Missing derived operation")?;
            let operand = args.get(3).ok_or("Missing derived operand")?;
            let (owner, result) = e::create_root(|| -> Result<e::AnimatedNode, String> {
                if operation == "interpolate" {
                    let array = |value: &Value| -> Result<Vec<f32>, String> {
                        value
                            .as_array()
                            .ok_or("Expected interpolation array")?
                            .iter()
                            .map(|v| parse_number(v).ok_or("Invalid interpolation value".into()))
                            .collect()
                    };
                    let input = array(operand)?;
                    let output = array(args.get(4).ok_or("Missing interpolation output")?)?;
                    if input.len() < 2
                        || input.len() != output.len()
                        || input.windows(2).any(|v| v[0] >= v[1])
                    {
                        return Err("Invalid interpolation breakpoints".into());
                    }
                    return Ok(source.interpolate(&input, &output));
                }
                let other = if let Some(name) = operand.as_str() {
                    e::AnimationOperand::from(&node(name)?)
                } else {
                    e::AnimationOperand::from(
                        parse_number(operand).ok_or("Invalid animation operand")?,
                    )
                };
                Ok(match operation {
                    "add" => source.add(other),
                    "sub" => source.sub(other),
                    "mul" => source.mul(other),
                    "div" => source.div(other),
                    "modulo" => source.modulo(other),
                    _ => return Err("Unknown derived operation".into()),
                })
            });
            match result {
                Ok(result) => {
                    derived()
                        .borrow_mut()
                        .insert(id.to_owned(), (owner, result));
                    Ok(json!(id))
                }
                Err(error) => {
                    owner.dispose();
                    Err(error)
                }
            }
        }
        "Animation.setOffset" => {
            get(id)?.set_offset(num(1)?);
            Ok(Value::Null)
        }
        "Animation.flattenOffset" => {
            get(id)?.flatten_offset();
            Ok(Value::Null)
        }
        "Animation.extractOffset" => {
            get(id)?.extract_offset();
            Ok(Value::Null)
        }
        "Animation.decay" => {
            let velocity = args
                .get(1)
                .filter(|v| !v.is_null())
                .map(|v| parse_number(v).ok_or("Invalid decay velocity"))
                .transpose()?;
            let deceleration = num(2)?;
            if !(0.0..1.0).contains(&deceleration) {
                return Err("Deceleration must be between zero and one".into());
            }
            Ok(json!(get(id)?.decay(velocity, deceleration).await))
        }
        "Animation.keyframes" => {
            let frames = args
                .get(1)
                .and_then(Value::as_array)
                .ok_or("Expected keyframes array")?
                .iter()
                .map(|v| {
                    parse_number(v)
                        .map(e::Keyframe::new)
                        .ok_or("Invalid keyframe")
                })
                .collect::<Result<Vec<_>, _>>()?;
            let duration = num(2)?;
            if frames.is_empty() || duration <= 0.0 {
                return Err("Keyframes require values and a positive duration".into());
            }
            let mut timing = e::KeyframeTiming::default();
            timing.duration_ms = duration;
            Ok(json!(get(id)?.keyframes(frames, timing).await))
        }
        "Animation.timing" => {
            let ease = match args.get(3).and_then(Value::as_str).unwrap_or("easeInOut") {
                "linear" => Easing::Linear,
                "ease" => Easing::EASE,
                "easeIn" => Easing::EaseIn,
                "easeOut" => Easing::EaseOut,
                "easeInOut" => Easing::EaseInOut,
                _ => return Err("Unsupported easing".into()),
            };
            let duration = num(2)?;
            if duration < 0.0 {
                return Err("Animation duration cannot be negative".into());
            }
            Ok(json!(get(id)?.timing(num(1)?, duration, ease).await))
        }
        "Animation.spring" => {
            let mut spring = e::Spring::default();
            if let Some(options) = args.get(2) {
                for (name, target) in [
                    ("stiffness", &mut spring.stiffness),
                    ("damping", &mut spring.damping),
                    ("mass", &mut spring.mass),
                ] {
                    if let Some(value) = options.get(name) {
                        *target = parse_number(value)
                            .filter(|n| *n > 0.0)
                            .ok_or_else(|| format!("Invalid spring {name}"))?;
                    }
                }
            }
            Ok(json!(get(id)?.spring(num(1)?, spring).await))
        }
        _ => Err(format!("Unknown NSH animation method '{method}'")),
    }
}
