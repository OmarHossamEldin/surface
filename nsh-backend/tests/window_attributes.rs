use nsh_core::desktop::{TitleBarControls, TitleBarStyle};
use surface_nsh_backend::window_attributes;

#[test]
fn reads_the_main_window_options() {
    let options = window_attributes(
        r#"{"title":"Notes","titleBar":{"style":"hidden","controls":"app"},"minSize":{"width":400,"height":560}}"#,
    )
    .unwrap();
    assert_eq!(options.title.as_deref(), Some("Notes"));
    let bar = options.title_bar.unwrap();
    assert_eq!(bar.style, TitleBarStyle::Hidden);
    assert_eq!(bar.controls, TitleBarControls::App);
    assert_eq!(options.min_size.unwrap().unwrap().width.0, 400.0);
    assert_eq!(options.resizable, None);
}

#[test]
fn refuses_options_it_cannot_use() {
    assert!(window_attributes("{").is_err());
    assert!(window_attributes(r#"{"titleBar":{"style":"sideways"}}"#).is_err());
}
