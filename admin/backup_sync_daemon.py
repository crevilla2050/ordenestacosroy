import os
import time
import shutil
import configparser
import hashlib
from pathlib import Path
from watchdog.observers import Observer
from watchdog.events import FileSystemEventHandler

import datetime

class BackupHandler(FileSystemEventHandler):
    def __init__(self, dest_dir, prefijo):
        self.dest_dir = dest_dir
        self.prefijo = prefijo

    def on_any_event(self, event):
        if event.is_directory:
            return
        if event.event_type in ('created', 'modified', 'moved'):
            self.handle_file(event.src_path)
        
        src_path = event.src_path

        today = datetime.date.today()
        dated_dir = os.path.join(self.dest_dir, "TRMorelos", "TRdumps", str(today.year), f"{today.month:02d}", f"{today.day:02d}")
        os.makedirs(dated_dir, exist_ok=True)

        now = datetime.datetime.now()
        date_prefix = now.strftime("%Y_%m_%d_%H%M%S")
        dest_filename = f"{self.prefijo}-{date_prefix}.zip"
        dest_path = os.path.join(dated_dir, dest_filename)

        try:
            shutil.copy2(src_path, dest_path)
            print(f"Copied {src_path} to {dest_path}")

            # Verify size
            src_size = os.path.getsize(src_path)
            dest_size = os.path.getsize(dest_path)

            if src_size != dest_size:
                print(f"Size mismatch: source {src_size} bytes, dest {dest_size} bytes. Not deleting source.")
                return

            # Verify checksum
            src_hash = sha256_checksum(src_path)
            dest_hash = sha256_checksum(dest_path)

            if src_hash != dest_hash:
                print("Hash mismatch after copy. Not deleting source.")
                return

            # All good – safe to delete
            os.remove(src_path)
            print(f"Deleted original file {src_path}")

        except Exception as e:
            print(f"Error during copy/verify/delete: {e}")

def sha256_checksum(filename, block_size=65536):
    sha256 = hashlib.sha256()
    with open(filename, "rb") as f:
        for block in iter(lambda: f.read(block_size), b""):
            sha256.update(block)
    return sha256.hexdigest()

def read_config():
    home = str(Path.home())
    config_path = os.path.join(home, ".tacosroy", "tacosroy.conf")
    config = configparser.ConfigParser()
    config.read(config_path)
    cloud_dir = config.get("Application", "CloudDirectory").strip('"').strip("'")
    prefijo = config.get("DB", "Prefijo").strip('"').strip("'")
    return cloud_dir, prefijo

def main():
    _, prefijo = read_config()
    home = str(Path.home())
    backups_dir = "/var/www/html/ordenestacosroy/backups"
    dropbox_dir = os.path.join(home, "Dropbox")  # Use Dropbox directly in home directory

    if not os.path.exists(dropbox_dir):
        print(f"Dropbox directory {dropbox_dir} does not exist. Creating it.")
        os.makedirs(dropbox_dir, exist_ok=True)

    event_handler = BackupHandler(dropbox_dir, prefijo)
    observer = Observer()
    observer.schedule(event_handler, backups_dir, recursive=False)
    observer.start()
    print(f"Monitoring {backups_dir} and copying new files to {dropbox_dir}")

    try:
        while True:
            time.sleep(1)
    except KeyboardInterrupt:
        observer.stop()
    observer.join()

if __name__ == "__main__":
    main()
