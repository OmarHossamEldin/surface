//! Private PHP server → native plugin transport. No HTTP plugin endpoint.
use super::{native_plugins, random_token, Result};
use serde::Deserialize;
use serde_json::{json, Value};
use std::{
    collections::BTreeSet,
    env, fs,
    io::{BufRead, BufReader, Read, Write},
    os::unix::{
        fs::DirBuilderExt,
        net::{UnixListener, UnixStream},
    },
    path::{Path, PathBuf},
    thread,
    time::Duration,
};

pub struct Bridge {
    pub socket: PathBuf,
}

#[derive(Deserialize)]
#[serde(deny_unknown_fields)]
struct Request {
    version: u8,
    plugin: String,
    operation: String,
    payload: Value,
}

impl Bridge {
    pub fn start(allowed: BTreeSet<String>) -> Result<Self> {
        let directory =
            PathBuf::from(env::var_os("SURFACE_PLUGIN_DIR").ok_or("Missing plugin directory")?);
        for route in &allowed {
            let (id, op) = route.split_once('.').ok_or("Expected plugin.operation")?;
            if !native_plugins::valid_id(id) || !native_plugins::valid_operation(op) {
                return Err(format!("Invalid Web Mode operation: {route}").into());
            }
            native_plugins::plugin_path(&directory, id)?;
        }
        let dir = env::temp_dir().join(format!("surface-{}", &random_token()?[..24]));
        fs::DirBuilder::new().mode(0o700).create(&dir)?;
        let bridge = Self {
            socket: dir.join("native"),
        };
        let listener = UnixListener::bind(&bridge.socket)?;
        thread::Builder::new()
            .name("surface-web-plugins".into())
            .spawn(move || {
                for stream in listener.incoming().flatten() {
                    let _ = serve(stream, &allowed, &directory);
                }
            })?;
        Ok(bridge)
    }
}

fn serve(mut stream: UnixStream, allowed: &BTreeSet<String>, directory: &Path) -> Result<()> {
    stream.set_read_timeout(Some(Duration::from_secs(5)))?;
    stream.set_write_timeout(Some(Duration::from_secs(5)))?;
    let mut input = String::new();
    BufReader::new((&stream).take(1_048_576)).read_line(&mut input)?;
    let request: Request = serde_json::from_str(&input)?;
    let reply = if input.ends_with('\n')
        && request.version == 1
        && native_plugins::valid_id(&request.plugin)
        && (request.payload.is_object() || request.payload.is_array())
        && allowed.contains(&format!("{}.{}", request.plugin, request.operation))
    {
        native_plugins::dispatch(
            request.plugin.as_bytes(),
            request.operation.as_bytes(),
            &serde_json::to_vec(&request.payload)?,
            Some(directory),
        )
    } else {
        json!({"ok":false,"error":"Operation not enabled for Web Mode"})
    };
    serde_json::to_writer(&mut stream, &reply)?;
    stream.write_all(b"\n")?;
    Ok(())
}

impl Drop for Bridge {
    fn drop(&mut self) {
        let _ = fs::remove_file(&self.socket);
        if let Some(dir) = self.socket.parent() {
            let _ = fs::remove_dir(dir);
        }
    }
}
