//! Declarative drawing commands backed by NSH's native Painter.
use nsh_core::{
    element::Painter,
    geometry::{point, px, Bounds, Percentage, Radians, Size},
    Hsla,
};
use serde_json::Value;

pub(crate) fn painter(commands: &Value) -> Result<Painter, String> {
    let commands = commands
        .as_array()
        .ok_or("Canvas commands must be an array")?;
    let mut painter = Painter::new();
    for command in commands {
        let command = command
            .as_array()
            .ok_or("Canvas command must be an array")?;
        let op = command
            .first()
            .and_then(Value::as_str)
            .ok_or("Canvas command needs a name")?;
        let number = |i: usize| {
            command
                .get(i)
                .and_then(Value::as_f64)
                .map(|n| n as f32)
                .filter(|n| n.is_finite())
                .ok_or_else(|| format!("Canvas {op}: argument {i} must be a finite number"))
        };
        let string = |i: usize| {
            command
                .get(i)
                .and_then(Value::as_str)
                .ok_or_else(|| format!("Canvas {op}: argument {i} must be a string"))
        };
        let animated = |i: usize| {
            crate::animations::canvas_arg(command.get(i).ok_or("Missing drawing argument")?)
        };
        let color = |i| string(i)?.parse::<Hsla>().map_err(|e| e.to_string());
        let point_at = |i| -> Result<_, String> { Ok(point(px(number(i)?), px(number(i + 1)?))) };
        let rect = || -> Result<Bounds<nsh_core::geometry::Points>, String> {
            Ok(Bounds::new(
                point(px(number(1)?), px(number(2)?)),
                Size::new(px(number(3)?), px(number(4)?)),
            ))
        };
        painter = match op {
            "save" => painter.save(),
            "restore" => painter.restore(),
            "translate" => painter.translate(animated(1)?, animated(2)?),
            "scale" => painter.scale(animated(1)?, animated(2)?),
            "rotate" => painter.rotate(animated(1)?),
            "transform" => painter.transform([
                number(1)?,
                number(2)?,
                number(3)?,
                number(4)?,
                number(5)?,
                number(6)?,
            ]),
            "setTransform" => painter.set_transform([
                number(1)?,
                number(2)?,
                number(3)?,
                number(4)?,
                number(5)?,
                number(6)?,
            ]),
            "resetTransform" => painter.reset_transform(),
            "beginPath" => painter.begin_path(),
            "closePath" => painter.close_path(),
            "moveTo" => painter.move_to(animated(1)?, animated(2)?),
            "lineTo" => painter.line_to(animated(1)?, animated(2)?),
            "quadraticCurveTo" => painter.quadratic_curve_to(
                point(
                    nsh_core::element::CanvasArg::from(number(1)?),
                    nsh_core::element::CanvasArg::from(number(2)?),
                ),
                point(
                    nsh_core::element::CanvasArg::from(number(3)?),
                    nsh_core::element::CanvasArg::from(number(4)?),
                ),
            ),
            "bezierCurveTo" => painter.bezier_curve_to(
                point(
                    nsh_core::element::CanvasArg::from(number(1)?),
                    nsh_core::element::CanvasArg::from(number(2)?),
                ),
                point(
                    nsh_core::element::CanvasArg::from(number(3)?),
                    nsh_core::element::CanvasArg::from(number(4)?),
                ),
                point(
                    nsh_core::element::CanvasArg::from(number(5)?),
                    nsh_core::element::CanvasArg::from(number(6)?),
                ),
            ),
            "arc" => painter.arc(number(1)?, number(2)?, number(3)?, number(4)?, number(5)?),
            "arcCounterclockwise" => painter.arc_counterclockwise(
                number(1)?,
                number(2)?,
                number(3)?,
                number(4)?,
                number(5)?,
            ),
            "arcTo" => painter.arc_to(point_at(1)?, point_at(3)?, px(number(5)?)),
            "ellipse" => painter.ellipse(
                point_at(1)?,
                Size::new(px(number(3)?), px(number(4)?)),
                Radians(number(5)?),
                Radians(number(6)?),
                Radians(number(7)?),
                command.get(8).and_then(Value::as_bool).unwrap_or(false),
            ),
            "rect" => painter.rect(rect()?),
            "roundRect" => painter.round_rect(rect()?, px(number(5)?)),
            "fill" => painter.fill(),
            "fillWith" => painter.fill_with(
                nsh_core::element::from_json(command.get(1).ok_or("Missing fill rule")?)
                    .map_err(|e| e.to_string())?,
            ),
            "stroke" => painter.stroke(),
            "clip" => painter.clip(),
            "clipWith" => painter.clip_with(
                nsh_core::element::from_json(command.get(1).ok_or("Missing clip rule")?)
                    .map_err(|e| e.to_string())?,
            ),
            "fillRect" => painter.fill_rect(animated(1)?, animated(2)?, animated(3)?, animated(4)?),
            "strokeRect" => painter.stroke_rect(rect()?),
            "clearRect" => painter.clear_rect(rect()?),
            "fillColor" => painter.fill_color(color(1)?),
            "strokeColor" => painter.stroke_color(color(1)?),
            "lineWidth" => painter.line_width(animated(1)?),
            "lineCap" => painter.line_cap(
                nsh_core::element::from_json(command.get(1).ok_or("Missing line cap")?)
                    .map_err(|e| e.to_string())?,
            ),
            "lineJoin" => painter.line_join(
                nsh_core::element::from_json(command.get(1).ok_or("Missing line join")?)
                    .map_err(|e| e.to_string())?,
            ),
            "miterLimit" => painter.miter_limit(number(1)?),
            "lineDashOffset" => painter.line_dash_offset(animated(1)?),
            "lineDash" => {
                let segments = command
                    .get(1)
                    .and_then(Value::as_array)
                    .ok_or("lineDash expects an array")?
                    .iter()
                    .map(|v| {
                        v.as_f64()
                            .map(|n| px(n as f32))
                            .ok_or("Invalid dash length")
                    })
                    .collect::<Result<Vec<_>, _>>()?;
                painter.line_dash(&segments)
            }
            "globalAlpha" => painter.global_alpha(animated(1)?),
            "composite" => painter.composite(
                nsh_core::canvas::Composite::parse(string(1)?).ok_or("Invalid composite mode")?,
            ),
            "shadow" => painter.shadow(color(1)?, px(number(2)?), point_at(3)?),
            "font" => painter.font(string(1)?),
            "textAlign" => painter.text_align(
                nsh_core::element::from_json(command.get(1).ok_or("Missing alignment")?)
                    .map_err(|e| e.to_string())?,
            ),
            "textBaseline" => painter.text_baseline(
                nsh_core::element::from_json(command.get(1).ok_or("Missing baseline")?)
                    .map_err(|e| e.to_string())?,
            ),
            "fillText" => painter.fill_text(string(1)?, animated(2)?, animated(3)?),
            "strokeText" => painter.stroke_text(string(1)?, animated(2)?, animated(3)?),
            "fillTextMaxWidth" => {
                painter.fill_text_max_width(string(1)?, number(2)?, number(3)?, px(number(4)?))
            }
            "strokeTextMaxWidth" => {
                painter.stroke_text_max_width(string(1)?, number(2)?, number(3)?, px(number(4)?))
            }
            "fillSvg" => painter.fill_svg(string(1)?),
            "strokeSvg" => painter.stroke_svg(string(1)?),
            "clipSvg" => painter.clip_path(
                &nsh_core::canvas::svg_path(string(1)?),
                nsh_core::canvas::FillRule::NonZero,
            ),
            "drawImage" => painter.draw_image(
                string(1)?,
                Bounds::new(point_at(2)?, Size::new(px(number(4)?), px(number(5)?))),
            ),
            "fillLinearGradient"
            | "strokeLinearGradient"
            | "fillRadialGradient"
            | "strokeRadialGradient"
            | "fillConicGradient"
            | "strokeConicGradient" => {
                use nsh_core::canvas::CanvasGradient;
                let (mut gradient, stops_index) = if op.ends_with("RadialGradient") {
                    (
                        CanvasGradient::radial(
                            point_at(1)?,
                            px(number(3)?),
                            point_at(4)?,
                            px(number(6)?),
                        ),
                        7,
                    )
                } else if op.ends_with("ConicGradient") {
                    (CanvasGradient::conic(Radians(number(1)?), point_at(2)?), 4)
                } else {
                    (CanvasGradient::linear(point_at(1)?, point_at(3)?), 5)
                };
                let stops = command
                    .get(stops_index)
                    .and_then(Value::as_array)
                    .ok_or("Gradient needs color stops")?;
                for stop in stops {
                    let offset = stop
                        .get(0)
                        .and_then(Value::as_f64)
                        .ok_or("Invalid gradient stop")?;
                    let color = stop
                        .get(1)
                        .and_then(Value::as_str)
                        .ok_or("Invalid gradient color")?
                        .parse::<Hsla>()
                        .map_err(|e| e.to_string())?;
                    gradient = gradient.add_color_stop(Percentage(offset as f32), color);
                }
                if op.starts_with("fill") {
                    painter.fill_style(gradient)
                } else {
                    painter.stroke_style(gradient)
                }
            }
            _ => return Err(format!("Unsupported Canvas command '{op}'")),
        };
    }
    Ok(painter)
}

pub(crate) async fn render(args: &[Value]) -> Result<Value, String> {
    use base64::{engine::general_purpose::STANDARD, Engine};
    let drawing = painter(args.first().ok_or("Missing Canvas commands")?)?;
    let dimension = |i| {
        args.get(i)
            .and_then(Value::as_f64)
            .map(|n| n as f32)
            .filter(|n| n.is_finite() && *n > 0.0)
            .ok_or("Canvas dimensions must be positive")
    };
    let size = Size::new(px(dimension(1)?), px(dimension(2)?));
    let mut options = nsh_core::canvas::render::RenderOptions::default();
    if args.get(3).is_some() {
        options.scale = Some(dimension(3)?);
    }
    let result = drawing
        .render(size, options)
        .await
        .map_err(|error| format!("{error:?}"))?;
    Ok(serde_json::json!({"mime":"image/png","base64":STANDARD.encode(result)}))
}

pub(crate) fn hit_test(args: &[Value]) -> Result<Value, String> {
    let drawing = painter(args.first().ok_or("Missing Canvas commands")?)?;
    let coord = |i| {
        args.get(i)
            .and_then(Value::as_f64)
            .map(|n| px(n as f32))
            .ok_or("Missing coordinate")
    };
    let point = point(coord(1)?, coord(2)?);
    let mode = args.get(3).and_then(Value::as_str).unwrap_or("fill");
    let hit = match mode {
        "fill" => drawing.is_point_in_path(point, nsh_core::canvas::FillRule::NonZero),
        "evenOdd" => drawing.is_point_in_path(point, nsh_core::canvas::FillRule::EvenOdd),
        "stroke" => drawing.is_point_in_stroke(point),
        _ => return Err("Unknown Canvas hit-test mode".into()),
    };
    Ok(serde_json::json!(hit))
}

#[cfg(test)]
#[test]
fn canvas_path_hit_testing() {
    use serde_json::json;
    let commands = json!([["beginPath"], ["rect", 10, 20, 100, 50]]);
    assert_eq!(
        hit_test(&[commands.clone(), json!(30), json!(40)]).unwrap(),
        json!(true)
    );
    assert_eq!(
        hit_test(&[commands, json!(300), json!(400)]).unwrap(),
        json!(false)
    );
}
